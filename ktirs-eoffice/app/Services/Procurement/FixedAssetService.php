<?php

namespace App\Services\Procurement;

use App\Enums\AssetCondition;
use App\Enums\AssetDisposalMethod;
use App\Enums\FixedAssetCategory;
use App\Enums\FixedAssetStatus;
use App\Models\Department;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\Finance\BudgetService;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use App\Support\ReferenceNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The general fixed-asset register, kept by Procurement: assets are entered (several alike at once,
 * such as a set of chairs, each with its own tag), moved between offices and custodians, sent for
 * repair and brought back, and their condition noted. Procurement or the head of the department
 * holding an asset asks for its disposal; the head of Procurement approves and records how it went.
 */
class FixedAssetService
{
    use Concerns;

    /** @return Collection<int, FixedAsset> */
    public function register(array $data, User $by, ?array $files = null): Collection
    {
        $this->mustBeOfficer($by);
        $count = max(1, min(100, (int) ($data['quantity'] ?? 1)));
        $place = $this->place($data);
        $category = FixedAssetCategory::from($data['category']);
        $assets = DB::transaction(function () use ($data, $by, $files, $count, $place, $category) {
            $made = collect();
            for ($i = 0; $i < $count; $i++) {
                $asset = FixedAsset::create($place + [
                    'tag' => ReferenceNumber::assetTag($category->code()), 'name' => $data['name'], 'category' => $category,
                    'make_model' => $data['make_model'] ?? null, 'serial_number' => $count === 1 ? ($data['serial_number'] ?? null) : null,
                    'acquired_on' => $data['acquired_on'] ?? null, 'cost' => $data['cost'] ?? null, 'supplier_id' => $data['supplier_id'] ?? null,
                    'purchase_order_id' => $data['purchase_order_id'] ?? null, 'condition' => AssetCondition::from($data['condition'] ?? 'good'),
                    'status' => FixedAssetStatus::InUse, 'notes' => $data['notes'] ?? null, 'created_by' => $by->id,
                ]);
                if ($i === 0) {
                    Attachments::storeMany($files, $asset, $by, 'acquisition');
                }
                $this->event($asset, $by, 'Entered in the register'.($asset->order ? ' from '.$asset->order->number : '').'; at '.$asset->whereabouts().'.');
                $made->push($asset);
            }

            return $made;
        });
        $this->log($assets->first(), $by, 'asset_registered', 'Registered '.$count.' fixed asset(s): '.$data['name']);

        return $assets;
    }

    public function update(FixedAsset $asset, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeHeld($asset);
        $asset->fill([
            'name' => $data['name'], 'make_model' => $data['make_model'] ?? null, 'serial_number' => $data['serial_number'] ?? null,
            'acquired_on' => $data['acquired_on'] ?? null, 'cost' => $data['cost'] ?? null, 'supplier_id' => $data['supplier_id'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);
        $changed = array_keys($asset->getDirty());
        $asset->save();
        if ($changed) {
            $this->event($asset, $by, 'Details corrected ('.str_replace('_', ' ', implode(', ', $changed)).').');
        }
    }

    /** Moved to another office, place or custodian. */
    public function transfer(FixedAsset $asset, array $data, string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeHeld($asset);
        $from = $asset->whereabouts().($asset->custodian ? ' ('.$asset->custodian->name.')' : '');
        $asset->forceFill($this->place($data))->save();
        $asset->refresh();
        $this->event($asset, $by, 'Moved from '.$from.' to '.$asset->whereabouts().($asset->custodian ? ' ('.$asset->custodian->name.')' : '').': '.$note);
        $this->log($asset, $by, 'asset_transferred', 'Moved '.$asset->tag);
        $this->tell([$asset->custodian], $by, 'Asset in your care: '.$asset->tag, $asset->name.', at '.$asset->whereabouts().'.', 'procurement.assets.show', [$asset->id], $asset->tag);
    }

    public function sendForRepair(FixedAsset $asset, string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($asset->status !== FixedAssetStatus::InUse) {
            throw ValidationException::withMessages(['note' => 'Only an asset in use is sent for repair.']);
        }
        $asset->forceFill(['status' => FixedAssetStatus::UnderRepair])->save();
        $this->event($asset, $by, 'Sent for repair: '.$note);
    }

    public function backFromRepair(FixedAsset $asset, AssetCondition $condition, string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($asset->status !== FixedAssetStatus::UnderRepair) {
            throw ValidationException::withMessages(['note' => 'This asset is not under repair.']);
        }
        $asset->forceFill(['status' => FixedAssetStatus::InUse, 'condition' => $condition])->save();
        $this->event($asset, $by, 'Back from repair, '.strtolower($condition->label()).': '.$note);
    }

    /** The condition as found on inspection or a verification exercise. */
    public function setCondition(FixedAsset $asset, AssetCondition $condition, ?string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeHeld($asset);
        $asset->forceFill(['condition' => $condition])->save();
        $this->event($asset, $by, 'Condition: '.strtolower($condition->label()).($note ? '. '.$note : '.'));
    }

    public function requestDisposal(FixedAsset $asset, string $reason, User $by): void
    {
        $head = $asset->directorate_id && in_array($asset->directorate_id, ProcurementAccess::directorateIds($by), true);
        if (! ProcurementAccess::isOfficer($by) && ! $head) {
            throw new AuthorizationException('Procurement, or the head of the department holding it, asks for an asset to be disposed of.');
        }
        if (! in_array($asset->status, [FixedAssetStatus::InUse, FixedAssetStatus::UnderRepair], true)) {
            throw ValidationException::withMessages(['reason' => 'This asset cannot be put up for disposal now.']);
        }
        $asset->forceFill(['status' => FixedAssetStatus::DisposalRequested, 'disposal_reason' => $reason, 'disposal_requested_by' => $by->id])->save();
        $this->event($asset, $by, 'Disposal requested: '.$reason);
        $this->log($asset, $by, 'asset_disposal_requested', 'Asked to dispose of '.$asset->tag);
        $this->tell(ProcurementAccess::managers(), $by, 'Asset disposal to approve: '.$asset->tag, $asset->name.'. '.$reason, 'procurement.assets.show', [$asset->id], $asset->tag);
    }

    public function approveDisposal(FixedAsset $asset, array $data, User $by): void
    {
        $this->mustBeManager($by);
        if ($asset->status !== FixedAssetStatus::DisposalRequested) {
            throw ValidationException::withMessages(['disposal_method' => 'No disposal has been asked for.']);
        }
        if ($asset->disposal_requested_by === $by->id && ! $by->isEc()) {
            throw ValidationException::withMessages(['disposal_method' => 'The disposal is approved by someone other than the officer who asked for it.']);
        }
        $method = AssetDisposalMethod::from($data['disposal_method']);
        $asset->forceFill([
            'status' => FixedAssetStatus::Disposed, 'disposal_method' => $method, 'disposed_on' => $data['disposed_on'],
            'disposal_value' => $data['disposal_value'] ?? null, 'disposal_approved_by' => $by->id, 'custodian_id' => null,
        ])->save();
        $this->event($asset, $by, 'Disposed of: '.strtolower($method->label())
            .(($data['disposal_value'] ?? null) ? ', '.BudgetService::naira($data['disposal_value']) : '').(($data['note'] ?? null) ? '. '.$data['note'] : '.'));
        $this->log($asset, $by, 'asset_disposed', 'Approved the disposal of '.$asset->tag);
    }

    public function rejectDisposal(FixedAsset $asset, string $note, User $by): void
    {
        $this->mustBeManager($by);
        if ($asset->status !== FixedAssetStatus::DisposalRequested) {
            throw ValidationException::withMessages(['note' => 'No disposal has been asked for.']);
        }
        $asset->forceFill(['status' => FixedAssetStatus::InUse, 'disposal_reason' => null, 'disposal_requested_by' => null])->save();
        $this->event($asset, $by, 'Disposal not approved: '.$note);
        $this->tell([$asset->requester], $by, 'Asset disposal not approved: '.$asset->tag, $note, 'procurement.assets.show', [$asset->id], $asset->tag);
    }

    public function comment(FixedAsset $asset, string $body, User $by): void
    {
        if (! ProcurementAccess::canSeeAsset($by, $asset)) {
            throw new AuthorizationException('You cannot write on this asset.');
        }
        $this->event($asset, $by, $body, 'comment');
    }

    /** Office, place and custodian, checked to agree with each other. */
    private function place(array $data): array
    {
        $unit = ! empty($data['department_id']) ? Department::find($data['department_id']) : null;
        $dirId = $unit?->directorate_id ?? (! empty($data['directorate_id']) ? (int) $data['directorate_id'] : null);
        if ($unit && ! empty($data['directorate_id']) && (int) $data['directorate_id'] !== $unit->directorate_id) {
            throw ValidationException::withMessages(['department_id' => $unit->name.' is not under the department chosen.']);
        }
        $custodian = ! empty($data['custodian_id']) ? User::find($data['custodian_id']) : null;
        if ($custodian && ! $custodian->is_active) {
            throw ValidationException::withMessages(['custodian_id' => 'Choose an active member of staff.']);
        }
        if (! $dirId && ! trim((string) ($data['location'] ?? ''))) {
            throw ValidationException::withMessages(['location' => 'Say where the asset is.']);
        }

        return ['directorate_id' => $dirId, 'department_id' => $unit?->id, 'custodian_id' => $custodian?->id, 'location' => trim((string) ($data['location'] ?? ''))];
    }

    private function mustBeHeld(FixedAsset $asset): void
    {
        if ($asset->status === FixedAssetStatus::Disposed) {
            throw ValidationException::withMessages(['name' => 'This asset has been disposed of.']);
        }
    }

    private function mustBeOfficer(User $by): void
    {
        if (! ProcurementAccess::isOfficer($by)) {
            throw new AuthorizationException('Procurement keeps the fixed-asset register.');
        }
    }

    private function mustBeManager(User $by): void
    {
        if (! ProcurementAccess::isManager($by)) {
            throw new AuthorizationException('The head of Procurement approves disposals.');
        }
    }
}
