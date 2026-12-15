<?php

namespace App\Services\Ict;

use App\Enums\AssetCategory;
use App\Enums\AssetStatus;
use App\Enums\DisposalMethod;
use App\Models\Department;
use App\Models\IctAsset;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\IctAccess;
use App\Support\ReferenceNumber;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The ICT asset register. ICT officers register equipment (tagged KTIRS/ICTD/AST/…, or with the
 * tag it already carries), issue it to a member of staff or place it in an office, take it back to
 * the store, send it for repair and receive it back, and mark it faulty. Managers propose disposing
 * of it; once the approver (the EC, or as set) agrees, a manager records how it went. Every step is
 * kept in the asset's history.
 */
class AssetService
{
    public function register(array $data, User $by): IctAsset
    {
        $this->mustBeOfficer($by);
        $tag = isset($data['tag']) && trim((string) $data['tag']) !== '' ? mb_strtoupper(trim($data['tag'])) : null;
        if ($tag && IctAsset::where('tag', $tag)->exists()) {
            throw ValidationException::withMessages(['tag' => 'Another item already carries this tag.']);
        }
        $serial = isset($data['serial_number']) && trim((string) $data['serial_number']) !== '' ? trim($data['serial_number']) : null;
        if ($serial && ($same = IctAsset::active()->where('serial_number', $serial)->where('make', $data['make'])->first())) {
            throw ValidationException::withMessages(['serial_number' => 'This serial number is already on the register as '.$same->tag.'.']);
        }
        $holder = ($data['assigned_to'] ?? null) ? User::active()->find($data['assigned_to']) : null;
        if (($data['assigned_to'] ?? null) && ! $holder) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an active member of staff.']);
        }

        $asset = DB::transaction(function () use ($data, $by, $tag, $serial) {
            $asset = IctAsset::create([
                'tag' => $tag ?? ReferenceNumber::ict('AST'), 'category' => AssetCategory::from($data['category']), 'make' => $data['make'], 'model' => $data['model'] ?? null,
                'serial_number' => $serial, 'description' => $data['description'] ?? null, 'acquired_on' => $data['acquired_on'] ?? null, 'cost' => $data['cost'] ?? null,
                'supplier' => $data['supplier'] ?? null, 'purchase_ref' => $data['purchase_ref'] ?? null, 'warranty_until' => $data['warranty_until'] ?? null,
                'status' => AssetStatus::InStore, 'notes' => $data['notes'] ?? null, 'created_by' => $by->id,
            ]);
            $this->log($asset, 'registered', $by, ['note' => $asset->purchase_ref ? 'From '.$asset->purchase_ref : null]);

            return $asset;
        });
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_registered')->log('Registered '.$asset->label());

        if ($holder) {
            $this->assign($asset, $holder, $data, $by);
        } elseif (($data['department_id'] ?? null) || ($data['directorate_id'] ?? null) || ($data['location'] ?? null)) {
            $this->move($asset, $data, 'Placed on registration.', $by);
        }

        return $asset->fresh();
    }

    /** The details of the item (not where it is or who holds it). */
    public function update(IctAsset $asset, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $asset->fill(collect($data)->only(['category', 'make', 'model', 'serial_number', 'description', 'acquired_on', 'cost', 'supplier', 'purchase_ref', 'warranty_until', 'notes'])->all());
        $changed = array_keys($asset->getDirty());
        $asset->save();
        if ($changed) {
            activity('ict')->causedBy($by)->performedOn($asset)->event('asset_updated')->withProperties(['fields' => $changed])->log('Updated '.$asset->tag);
        }
    }

    /** Issue to a member of staff, from the store or from whoever held it. Placed in their unit unless another is given. */
    public function assign(IctAsset $asset, User $to, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! in_array($asset->status, [AssetStatus::InStore, AssetStatus::Assigned], true)) {
            throw ValidationException::withMessages(['assigned_to' => 'This item is '.mb_strtolower($asset->status->label()).'; it can be issued only from the store or from its holder.']);
        }
        if (! $to->is_active) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an active member of staff.']);
        }
        if ($asset->assigned_to === $to->id) {
            throw ValidationException::withMessages(['assigned_to' => 'It is already with '.$to->name.'.']);
        }
        [$dir, $unit] = $this->place($data, $to);
        $from = $asset->assigned_to;
        $asset->forceFill(['status' => AssetStatus::Assigned, 'assigned_to' => $to->id, 'directorate_id' => $dir, 'department_id' => $unit, 'location' => $data['location'] ?? null])->save();
        $this->log($asset, 'assigned', $by, ['from_user_id' => $from, 'to_user_id' => $to->id, 'note' => $data['note'] ?? null]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_assigned')->log('Issued '.$asset->tag.' to '.$to->name);
        if (! $to->is($by)) {
            $to->notify(new OfficeNotice('ICT equipment issued to you: '.$asset->label(), 'It is now in your care. Report any fault through the ICT help desk.', 'ict.assets.show', [$asset->id], 'ICT'));
        }
    }

    /** Back to the ICT store. */
    public function returnToStore(IctAsset $asset, ?string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! in_array($asset->status, [AssetStatus::Assigned, AssetStatus::Faulty], true)) {
            throw ValidationException::withMessages(['note' => 'Only an item in use or faulty is returned to the store.']);
        }
        $from = $asset->assigned_to;
        $asset->forceFill(['status' => AssetStatus::InStore, 'assigned_to' => null, 'directorate_id' => null, 'department_id' => null, 'location' => null])->save();
        $this->log($asset, 'returned', $by, ['from_user_id' => $from, 'note' => $note]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_returned')->log('Returned '.$asset->tag.' to the store');
    }

    /** Move to another office or room, keeping its holder (a shared printer, a router). */
    public function move(IctAsset $asset, array $data, ?string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($asset->status === AssetStatus::Disposed) {
            throw ValidationException::withMessages(['location' => 'This item has been disposed of.']);
        }
        [$dir, $unit] = $this->place($data, null);
        if (! $dir && ! ($data['location'] ?? null)) {
            throw ValidationException::withMessages(['directorate_id' => 'Say where it is going.']);
        }
        $asset->forceFill([
            'directorate_id' => $dir, 'department_id' => $unit, 'location' => $data['location'] ?? null,
            'status' => $asset->status === AssetStatus::InStore && $dir ? AssetStatus::Assigned : $asset->status,
        ])->save();
        $this->log($asset, 'moved', $by, ['note' => $note]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_moved')->log('Moved '.$asset->tag.' to '.$asset->fresh()->whereabouts());
    }

    /** Out for repair (in-house or with a vendor); the holder gets it back when it returns. */
    public function sendForRepair(IctAsset $asset, string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! in_array($asset->status, [AssetStatus::InStore, AssetStatus::Assigned, AssetStatus::Faulty], true)) {
            throw ValidationException::withMessages(['note' => 'This item is '.mb_strtolower($asset->status->label()).'.']);
        }
        $asset->forceFill(['status' => AssetStatus::UnderRepair])->save();
        $this->log($asset, 'repair', $by, ['note' => $note]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_repair')->log('Sent '.$asset->tag.' for repair: '.$note);
    }

    public function backFromRepair(IctAsset $asset, string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($asset->status !== AssetStatus::UnderRepair) {
            throw ValidationException::withMessages(['note' => 'This item is not under repair.']);
        }
        $asset->forceFill(['status' => $asset->assigned_to || $asset->directorate_id ? AssetStatus::Assigned : AssetStatus::InStore])->save();
        $this->log($asset, 'repaired', $by, ['note' => $note]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_repaired')->log($asset->tag.' back from repair');
        if ($asset->holder && ! $asset->holder->is($by)) {
            $asset->holder->notify(new OfficeNotice('Your equipment is back from repair: '.$asset->label(), $note, 'ict.assets.show', [$asset->id], 'ICT'));
        }
    }

    /** Not worth repairing, or waiting for a decision: managers decide whether to dispose of it. */
    public function markFaulty(IctAsset $asset, string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! in_array($asset->status, [AssetStatus::InStore, AssetStatus::Assigned, AssetStatus::UnderRepair], true)) {
            throw ValidationException::withMessages(['note' => 'This item is '.mb_strtolower($asset->status->label()).'.']);
        }
        $asset->forceFill(['status' => AssetStatus::Faulty])->save();
        $this->log($asset, 'faulty', $by, ['note' => $note]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_faulty')->log('Marked '.$asset->tag.' faulty: '.$note);
    }

    /** A manager proposes disposing of it; the approver is told (or it is approved at once if the approver proposes it). */
    public function proposeDisposal(IctAsset $asset, string $method, string $reason, User $by): void
    {
        $this->mustBeManager($by);
        $this->mustBeDisposable($asset, 'reason');
        if ($asset->awaitsDisposalApproval() || $asset->disposalApproved()) {
            throw ValidationException::withMessages(['reason' => 'Its disposal has already been proposed.']);
        }
        $asset->forceFill([
            'disposal_requested_by' => $by->id, 'disposal_requested_at' => now(), 'disposal_proposed_method' => DisposalMethod::from($method), 'disposal_reason' => $reason,
            'disposal_approved_by' => null, 'disposal_approved_at' => null, 'disposal_approval_note' => null,
        ])->save();
        $this->log($asset, 'disposal_proposed', $by, ['note' => DisposalMethod::from($method)->label().': '.$reason]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_disposal_proposed')->log('Proposed disposing of '.$asset->label());

        $approver = IctAccess::disposalApprover();
        if ($approver?->is($by)) {
            $this->decideDisposal($asset, true, null, $by);

            return;
        }
        $approver?->notify(new OfficeNotice('Disposal to approve: '.$asset->tag,
            $by->name.' proposes disposing of '.$asset->label().' ('.DisposalMethod::from($method)->label().'): '.$reason,
            'ict.assets.show', ['asset' => $asset->id], $asset->tag));
    }

    /** The approver agrees, or keeps it on the register; the manager who proposed it is told. */
    public function decideDisposal(IctAsset $asset, bool $approve, ?string $note, User $by): void
    {
        if (! IctAccess::approvesDisposal($by)) {
            throw new AuthorizationException('Only the approver decides on disposing of equipment.');
        }
        if (! $asset->awaitsDisposalApproval()) {
            throw ValidationException::withMessages(['decision' => 'Nothing is waiting for approval.']);
        }
        if (! $approve && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => 'Say why it is kept.']);
        }
        $requester = $asset->disposalRequester;
        if ($approve) {
            $asset->forceFill(['disposal_approved_by' => $by->id, 'disposal_approved_at' => now(), 'disposal_approval_note' => $note])->save();
            $this->log($asset, 'disposal_approved', $by, ['note' => $note]);
        } else {
            $asset->forceFill(['disposal_requested_by' => null, 'disposal_requested_at' => null, 'disposal_proposed_method' => null, 'disposal_reason' => null, 'disposal_approval_note' => $note])->save();
            $this->log($asset, 'disposal_refused', $by, ['note' => $note]);
        }
        activity('ict')->causedBy($by)->performedOn($asset)->event($approve ? 'asset_disposal_approved' : 'asset_disposal_refused')
            ->log(($approve ? 'Approved disposing of ' : 'Did not approve disposing of ').$asset->label());
        if ($requester && ! $requester->is($by)) {
            $requester->notify(new OfficeNotice(($approve ? 'Disposal approved: ' : 'Disposal not approved: ').$asset->tag,
                $by->name.($approve ? ' approved disposing of ' : ' did not approve disposing of ').$asset->label().($note ? ': '.$note : '.'),
                'ict.assets.show', ['asset' => $asset->id], $asset->tag));
        }
    }

    /** Once approved, a manager records the disposal: it leaves the register (it stays in the records as disposed). */
    public function dispose(IctAsset $asset, string $method, string $on, string $note, User $by): void
    {
        $this->mustBeManager($by);
        $this->mustBeDisposable($asset, 'method');
        if (! $asset->disposalApproved()) {
            throw ValidationException::withMessages(['method' => 'Its disposal has not been approved yet.']);
        }
        $date = CarbonImmutable::parse($on);
        if ($date->isAfter(today())) {
            throw ValidationException::withMessages(['disposed_on' => 'The date cannot be in the future.']);
        }
        if ($asset->disposal_approved_at && $date->isBefore($asset->disposal_approved_at->toImmutable()->startOfDay())) {
            throw ValidationException::withMessages(['disposed_on' => 'The date cannot be before the approval.']);
        }
        $from = $asset->assigned_to;
        $asset->forceFill([
            'status' => AssetStatus::Disposed, 'disposed_on' => $date, 'disposal_method' => DisposalMethod::from($method), 'disposal_note' => $note, 'disposed_by' => $by->id,
            'assigned_to' => null, 'directorate_id' => null, 'department_id' => null, 'location' => null,
        ])->save();
        $this->log($asset, 'disposed', $by, ['from_user_id' => $from, 'note' => DisposalMethod::from($method)->label().': '.$note]);
        activity('ict')->causedBy($by)->performedOn($asset)->event('asset_disposed')->log('Disposed of '.$asset->label().' ('.DisposalMethod::from($method)->label().')');
    }

    private function mustBeManager(User $by): void
    {
        if (! IctAccess::isManager($by)) {
            throw new AuthorizationException('Only an ICT manager disposes of equipment.');
        }
    }

    private function mustBeDisposable(IctAsset $asset, string $field): void
    {
        if (! in_array($asset->status, [AssetStatus::InStore, AssetStatus::Faulty, AssetStatus::UnderRepair], true)) {
            throw ValidationException::withMessages([$field => $asset->status === AssetStatus::Disposed ? 'It has already been disposed of.' : 'Take it back to the store first.']);
        }
    }

    /** The unit chosen (and its department), or the holder's. @return array{0: ?int, 1: ?int} */
    private function place(array $data, ?User $holder): array
    {
        if ($unitId = $data['department_id'] ?? null) {
            $unit = Department::findOrFail($unitId);

            return [$unit->directorate_id, $unit->id];
        }
        if ($dirId = $data['directorate_id'] ?? null) {
            return [(int) $dirId, null];
        }

        return [$holder?->directorate_id, $holder?->department_id];
    }

    private function log(IctAsset $asset, string $action, User $by, array $extra = []): void
    {
        $asset->movements()->create([
            'action' => $action, 'to_user_id' => $asset->assigned_to, 'directorate_id' => $asset->directorate_id, 'department_id' => $asset->department_id,
            'location' => $asset->location, 'user_id' => $by->id,
        ] + $extra);
    }

    private function mustBeOfficer(User $by): void
    {
        if (! IctAccess::isOfficer($by)) {
            throw new AuthorizationException('Only ICT officers keep the asset register.');
        }
    }
}
