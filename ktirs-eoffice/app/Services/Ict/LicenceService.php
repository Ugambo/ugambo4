<?php

namespace App\Services\Ict;

use App\Enums\LicenceKind;
use App\Models\IctLicence;
use App\Models\User;
use App\Support\IctAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Licences, subscriptions, domains and support contracts: ICT officers record them and each
 * renewal (the new period, what it cost, the order or receipt), or mark one as no longer renewed.
 * Managers delete an entry made in error. Licence keys and passwords are never stored here.
 */
class LicenceService
{
    private const FIELDS = ['name', 'kind', 'vendor', 'reference', 'seats', 'starts_on', 'expires_on', 'cost', 'responsible_id', 'notes'];

    public function create(array $data, User $by): IctLicence
    {
        $this->mustBeOfficer($by);
        $this->checkPeriod($data['starts_on'] ?? null, $data['expires_on']);
        $licence = IctLicence::create(collect($data)->only(self::FIELDS)->all() + ['kind' => LicenceKind::from($data['kind']), 'is_active' => true, 'created_by' => $by->id]);
        activity('ict')->causedBy($by)->performedOn($licence)->event('licence_added')->log('Added licence '.$licence->name.' (expires '.$licence->expires_on->format('j M Y').')');

        return $licence;
    }

    public function update(IctLicence $licence, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->checkPeriod($data['starts_on'] ?? null, $data['expires_on']);
        $licence->fill(collect($data)->only(self::FIELDS)->all());
        $changed = array_keys($licence->getDirty());
        $licence->save();
        if ($changed) {
            activity('ict')->causedBy($by)->performedOn($licence)->event('licence_updated')->withProperties(['fields' => $changed])->log('Updated licence '.$licence->name);
        }
    }

    public function renew(IctLicence $licence, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $starts = CarbonImmutable::parse($data['starts_on']);
        $expires = CarbonImmutable::parse($data['expires_on']);
        $this->checkPeriod($starts, $expires);
        if ($expires->lte($licence->expires_on)) {
            throw ValidationException::withMessages(['expires_on' => 'The new expiry must be after the current one ('.$licence->expires_on->format('j M Y').').']);
        }
        DB::transaction(function () use ($licence, $data, $by, $starts, $expires) {
            $licence->renewals()->create([
                'previous_expiry' => $licence->expires_on, 'starts_on' => $starts, 'expires_on' => $expires, 'cost' => $data['cost'] ?? null,
                'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'user_id' => $by->id,
            ]);
            $licence->forceFill(['starts_on' => $starts, 'expires_on' => $expires, 'cost' => $data['cost'] ?? $licence->cost, 'is_active' => true])->save();
        });
        activity('ict')->causedBy($by)->performedOn($licence)->event('licence_renewed')->log('Renewed '.$licence->name.' to '.$expires->format('j M Y'));
    }

    /** No longer renewed: kept for the record, no more reminders. */
    public function lapse(IctLicence $licence, string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! $licence->is_active) {
            throw ValidationException::withMessages(['note' => 'It is already marked as not renewed.']);
        }
        $licence->forceFill(['is_active' => false, 'notes' => trim(($licence->notes ? $licence->notes."\n" : '').'Not renewed ('.today()->format('j M Y').'): '.$note)])->save();
        activity('ict')->causedBy($by)->performedOn($licence)->event('licence_lapsed')->log('Marked '.$licence->name.' as not renewed: '.$note);
    }

    public function delete(IctLicence $licence, User $by): void
    {
        if (! IctAccess::isManager($by)) {
            throw new AuthorizationException('Only an ICT manager deletes a licence entry.');
        }
        activity('ict')->causedBy($by)->event('licence_deleted')->withProperties(['name' => $licence->name, 'expires_on' => $licence->expires_on->toDateString()])->log('Deleted licence '.$licence->name);
        $licence->delete();
    }

    private function checkPeriod(mixed $starts, mixed $expires): void
    {
        if ($starts && CarbonImmutable::parse($expires)->lte(CarbonImmutable::parse($starts))) {
            throw ValidationException::withMessages(['expires_on' => 'The expiry must be after the start.']);
        }
    }

    private function mustBeOfficer(User $by): void
    {
        if (! IctAccess::isOfficer($by)) {
            throw new AuthorizationException('Only ICT officers keep the licences register.');
        }
    }
}
