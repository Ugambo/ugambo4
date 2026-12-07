<?php

namespace App\Services\Legal;

use App\Enums\AgreementKind;
use App\Models\LegalAgreement;
use App\Models\User;
use App\Support\Attachments;
use App\Support\LegalAccess;
use App\Support\ReferenceNumber;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The register of the Service's agreements: registered by a legal officer with the signed copy,
 * renewed or extended (a new end date), and terminated by a manager. Every step is in its history.
 */
class AgreementService
{
    public function register(array $data, ?array $files, User $by): LegalAgreement
    {
        $this->mustBeOfficer($by);
        $this->checkDates($data);
        $agreement = DB::transaction(function () use ($data, $files, $by) {
            $agreement = new LegalAgreement(collect($data)->only(['title', 'counterparty', 'directorate_id', 'value', 'signed_on', 'starts_on', 'ends_on', 'legal_advice_request_id', 'notes'])->all());
            $agreement->kind = AgreementKind::from($data['kind']);
            $agreement->forceFill(['number' => ReferenceNumber::legal('AGR'), 'status' => 'active', 'created_by' => $by->id])->save();
            $agreement->events()->create(['action' => 'registered', 'note' => $files ? count($files).' paper(s) attached.' : null, 'new_end' => $agreement->ends_on, 'user_id' => $by->id]);
            Attachments::storeMany($files, $agreement, $by, 'agreement');

            return $agreement;
        });
        activity('legal')->causedBy($by)->performedOn($agreement)->event('agreement_registered')->log('Registered agreement '.$agreement->number.': '.$agreement->title);

        return $agreement;
    }

    public function update(LegalAgreement $agreement, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->checkDates($data + ['ends_on' => $agreement->ends_on?->toDateString()]);
        $agreement->fill(collect($data)->only(['title', 'kind', 'counterparty', 'directorate_id', 'value', 'signed_on', 'starts_on', 'legal_advice_request_id', 'notes'])->all());
        if (! $agreement->isDirty()) {
            return;
        }
        $changed = array_keys($agreement->getDirty());
        $agreement->save();
        $agreement->events()->create(['action' => 'edited', 'note' => 'Changed: '.str_replace('_', ' ', implode(', ', $changed)).'.', 'user_id' => $by->id]);
    }

    /** A renewal, extension or variation that moves the end date (none: now open-ended). */
    public function renew(LegalAgreement $agreement, ?string $endsOn, ?string $value, string $note, ?array $files, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($agreement->isTerminated()) {
            throw ValidationException::withMessages(['ends_on' => 'The agreement was terminated.']);
        }
        $new = $endsOn ? CarbonImmutable::parse($endsOn) : null;
        if ($new && $agreement->ends_on && $new->lte($agreement->ends_on)) {
            throw ValidationException::withMessages(['ends_on' => 'The new end date must be after '.$agreement->ends_on->format('j M Y').'.']);
        }
        if ($new && $new->lt(today())) {
            throw ValidationException::withMessages(['ends_on' => 'The new end date has already passed.']);
        }
        DB::transaction(function () use ($agreement, $new, $value, $note, $files, $by) {
            $previous = $agreement->ends_on;
            $agreement->forceFill(['ends_on' => $new, 'value' => $value !== null && $value !== '' ? $value : $agreement->value])->save();
            $agreement->events()->create(['action' => 'renewed', 'note' => $note, 'previous_end' => $previous, 'new_end' => $new, 'user_id' => $by->id]);
            Attachments::storeMany($files, $agreement, $by, 'agreement');
        });
        activity('legal')->causedBy($by)->performedOn($agreement)->event('agreement_renewed')->log('Renewed '.$agreement->number.' to '.($new?->format('j M Y') ?? 'no end date'));
    }

    public function terminate(LegalAgreement $agreement, string $on, string $reason, User $by): void
    {
        if (! LegalAccess::isManager($by)) {
            throw new AuthorizationException('A legal manager records the termination of an agreement.');
        }
        if ($agreement->isTerminated()) {
            throw ValidationException::withMessages(['reason' => 'The agreement is already terminated.']);
        }
        $date = CarbonImmutable::parse($on);
        if ($date->gt(today()) || ($agreement->starts_on && $date->lt($agreement->starts_on))) {
            throw ValidationException::withMessages(['terminated_on' => 'The date of termination must be after the start and not in the future.']);
        }
        $agreement->forceFill(['status' => 'terminated', 'terminated_on' => $date, 'termination_reason' => $reason])->save();
        $agreement->events()->create(['action' => 'terminated', 'note' => $date->format('j M Y').': '.$reason, 'user_id' => $by->id]);
        activity('legal')->causedBy($by)->performedOn($agreement)->event('agreement_terminated')->log('Terminated '.$agreement->number.': '.$reason);
    }

    public function addNote(LegalAgreement $agreement, string $note, ?array $files, User $by): void
    {
        $this->mustBeOfficer($by);
        DB::transaction(function () use ($agreement, $note, $files, $by) {
            $agreement->events()->create(['action' => 'note', 'note' => $note.($files ? ' ('.count($files).' paper(s) attached)' : ''), 'user_id' => $by->id]);
            Attachments::storeMany($files, $agreement, $by, 'agreement');
        });
    }

    private function checkDates(array $data): void
    {
        $starts = ($data['starts_on'] ?? null) ? CarbonImmutable::parse($data['starts_on']) : null;
        $ends = ($data['ends_on'] ?? null) ? CarbonImmutable::parse($data['ends_on']) : null;
        $signed = ($data['signed_on'] ?? null) ? CarbonImmutable::parse($data['signed_on']) : null;
        if ($signed && $signed->gt(today())) {
            throw ValidationException::withMessages(['signed_on' => 'The date signed cannot be in the future.']);
        }
        if ($starts && $ends && $ends->lte($starts)) {
            throw ValidationException::withMessages(['ends_on' => 'The end date must be after the start.']);
        }
    }

    private function mustBeOfficer(User $by): void
    {
        if (! LegalAccess::isOfficer($by)) {
            throw new AuthorizationException('Only Legal Services keeps the agreements register.');
        }
    }
}
