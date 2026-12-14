<?php

namespace App\Services\Hr;

use App\Enums\IdCardKind;
use App\Enums\IdCardReason;
use App\Enums\IdCardStatus;
use App\Enums\StaffStatus;
use App\Models\IdCard;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\IdCardAccess;
use App\Support\ReferenceNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Staff ID cards. An officer asks for a card: the first one, a renewal near expiry, or a replacement when it is lost
 * (the lost card stops being valid at once), damaged or out of date. HR approves (asked for by HR, it is approved
 * already), prints it with the photo on the HR record, and hands it over; the card replaced then stops being valid.
 * When an officer leaves, HR records the card returned or withdrawn. Each card carries a QR code for checking it.
 */
class IdCardService
{
    public function request(StaffRecord $staff, ?IdCardReason $reason, ?string $note, User $by): IdCard
    {
        $self = $staff->user_id === $by->id;
        if (! $self && ! IdCardAccess::isManager($by)) {
            throw new AuthorizationException('Only the officer or HR can ask for a card.');
        }
        if (! $staff->status?->allowsLogin()) {
            throw ValidationException::withMessages(['reason' => $staff->displayName().' is not in service.']);
        }
        if ($pending = IdCard::where('staff_record_id', $staff->id)->pending()->first()) {
            throw ValidationException::withMessages(['reason' => 'A card is already on its way: '.mb_strtolower($pending->status->label()).'.']);
        }
        $current = IdCard::where('staff_record_id', $staff->id)->where('status', IdCardStatus::Issued->value)->latest('id')->first();
        if ($current && ! $reason && ! $current->isExpired() && ! $current->isExpiring()) {
            throw ValidationException::withMessages(['reason' => 'The card is valid until '.$current->expires_on->format('j M Y').'. Ask for a replacement only if it is lost, damaged or out of date.']);
        }
        if ($reason === IdCardReason::Lost && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say when and where the card was lost.']);
        }
        $kind = ! $current ? (IdCard::where('staff_record_id', $staff->id)->whereNotNull('printed_at')->exists() ? IdCardKind::Renewal : IdCardKind::New)
            : ($reason ? IdCardKind::Replacement : IdCardKind::Renewal);

        $card = DB::transaction(function () use ($staff, $reason, $note, $by, $current, $kind, $self) {
            if ($current && $reason === IdCardReason::Lost) {
                $current->forceFill(['status' => IdCardStatus::Lost, 'ended_at' => now(), 'end_note' => trim((string) $note)])->save();
                $this->event($current, $by, 'Reported lost: '.trim((string) $note));
            }
            $card = IdCard::create([
                'staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'kind' => $kind, 'reason' => $kind === IdCardKind::Replacement ? $reason : null,
                'status' => IdCardStatus::Requested, 'request_note' => $note ? trim($note) : null, 'requested_by' => $by->id, 'replaces_id' => $current?->id,
                'verification_code' => $this->code(),
            ]);
            $this->event($card, $by, ($self ? 'Asked for' : 'Asked for by HR').': '.mb_strtolower($kind->label()).($card->reason ? ' ('.mb_strtolower($card->reason->label()).')' : '').'.');
            if (! $self) {
                $this->approveNow($card, $by, null);
            }

            return $card;
        });
        if ($self) {
            $this->tell(IdCardAccess::managers(), $by, 'ID card asked for: '.$staff->displayName(), $kind->label().($card->reason ? ': '.mb_strtolower($card->reason->label()) : '').'.', 'hr.id-cards.show', [$card->id], null);
        }

        return $card;
    }

    public function decide(IdCard $card, bool $approve, ?string $note, User $by): void
    {
        $this->mustManage($by);
        if ($card->status !== IdCardStatus::Requested) {
            throw ValidationException::withMessages(['note' => 'This card is not waiting for approval.']);
        }
        if ($card->user_id === $by->id) {
            throw new AuthorizationException('Another HR officer approves your own card.');
        }
        DB::transaction(function () use ($card, $approve, $note, $by) {
            if ($approve) {
                $this->approveNow($card, $by, $note);
            } else {
                $card->forceFill(['status' => IdCardStatus::Declined, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => trim((string) $note), 'ended_at' => now()])->save();
                $this->event($card, $by, 'Not approved: '.trim((string) $note));
            }
        });
        $this->tell([$card->user], $by, $approve ? 'Your ID card is approved' : 'Your ID card request was not approved',
            $approve ? 'HR will tell you when it is ready to collect.' : trim((string) $note), 'hr.id-cards.show', [$card->id], $card->number);
    }

    /**
     * Prints cards approved (or reprints cards not yet handed over): fixes what each shows, dates it and sets its expiry.
     *
     * @param  Collection<int, IdCard>  $cards
     */
    public function markPrinted(Collection $cards, User $by): void
    {
        $this->mustManage($by);
        foreach ($cards as $card) {
            if (! in_array($card->status, [IdCardStatus::Approved, IdCardStatus::Printed], true)) {
                throw ValidationException::withMessages(['cards' => ($card->number ?? 'A card').' is not approved for printing.']);
            }
            if (! $card->staff?->photo_path) {
                throw ValidationException::withMessages(['cards' => $card->staff?->displayName().' has no photo on the HR record. Add it first.']);
            }
        }
        DB::transaction(function () use ($cards, $by) {
            foreach ($cards as $card) {
                if ($card->status === IdCardStatus::Printed) {
                    $this->event($card, $by, 'Printed again.');

                    continue;
                }
                $staff = $card->staff->loadMissing('directorate', 'department');
                $card->forceFill([
                    'status' => IdCardStatus::Printed, 'printed_by' => $by->id, 'printed_at' => now(), 'issued_on' => today()->toDateString(),
                    'expires_on' => today()->addYears((int) Setting::get('id_card_valid_years', 4))->subDay()->toDateString(),
                    'details' => [
                        'name' => trim(($staff->title ? $staff->title.' ' : '').$staff->first_name.' '.($staff->other_names ? mb_substr($staff->other_names, 0, 1).'. ' : '').$staff->surname),
                        'staff_number' => $staff->file_number, 'designation' => $staff->designation ?: $staff->rank?->label(),
                        'department' => $staff->directorate?->name, 'unit' => $staff->department?->name, 'grade' => $staff->grade_level, 'gender' => $staff->gender,
                    ],
                ])->save();
                $this->event($card, $by, 'Printed: valid until '.$card->expires_on->format('j M Y').'.');
                $this->tell([$card->user], $by, 'Your ID card is ready', 'Collect it from HR. Bring your old card, if you have one.', 'hr.id-cards.show', [$card->id], $card->number);
            }
        });
    }

    public function handOver(IdCard $card, ?string $note, User $by): void
    {
        $this->mustManage($by);
        if ($card->status !== IdCardStatus::Printed) {
            throw ValidationException::withMessages(['note' => 'Only a printed card can be handed over.']);
        }
        DB::transaction(function () use ($card, $note, $by) {
            $card->forceFill(['status' => IdCardStatus::Issued, 'handed_over_by' => $by->id, 'collected_at' => now()])->save();
            $this->event($card, $by, 'Handed over to the officer.'.($note ? ' '.trim($note) : ''));
            foreach (IdCard::where('staff_record_id', $card->staff_record_id)->where('id', '!=', $card->id)->where('status', IdCardStatus::Issued->value)->get() as $old) {
                $old->forceFill(['status' => IdCardStatus::Replaced, 'ended_at' => now(), 'end_note' => 'Replaced by '.$card->number.'.'])->save();
                $this->event($old, $by, 'Replaced by '.$card->number.'.');
            }
        });
    }

    /** The card stops being valid: returned to HR, reported lost, or withdrawn (for example not returned by an officer who left). */
    public function end(IdCard $card, IdCardStatus $status, string $note, User $by): void
    {
        $this->mustManage($by);
        if (! in_array($status, [IdCardStatus::Returned, IdCardStatus::Lost, IdCardStatus::Withdrawn], true)) {
            throw ValidationException::withMessages(['status' => 'Choose returned, lost or withdrawn.']);
        }
        if (! in_array($card->status, [IdCardStatus::Issued, IdCardStatus::Printed, IdCardStatus::Approved], true)) {
            throw ValidationException::withMessages(['status' => 'This card is not in use.']);
        }
        $card->forceFill(['status' => $status, 'ended_at' => now(), 'end_note' => trim($note)])->save();
        $this->event($card, $by, $status->label().': '.trim($note));
    }

    /** HR approves a card for every officer in service with none valid and none on its way. Returns how many. */
    public function approveForAll(User $by): int
    {
        $this->mustManage($by);
        $count = 0;
        DB::transaction(function () use ($by, &$count) {
            $busy = IdCard::query()->where(fn ($q) => $q->pending()->orWhere(fn ($i) => $i->where('status', IdCardStatus::Issued->value)->whereDate('expires_on', '>', today()->addDays((int) Setting::get('id_card_notice_days', 30)))))
                ->pluck('staff_record_id')->all();
            StaffRecord::where('status', StaffStatus::Active->value)->whereNotIn('id', $busy ?: [0])->orderBy('id')
                ->chunk(200, function ($records) use ($by, &$count) {
                    foreach ($records as $staff) {
                        $current = IdCard::where('staff_record_id', $staff->id)->where('status', IdCardStatus::Issued->value)->latest('id')->first();
                        $card = IdCard::create([
                            'staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'status' => IdCardStatus::Requested, 'requested_by' => $by->id,
                            'kind' => $current || IdCard::where('staff_record_id', $staff->id)->whereNotNull('printed_at')->exists() ? IdCardKind::Renewal : IdCardKind::New,
                            'replaces_id' => $current?->id, 'verification_code' => $this->code(),
                        ]);
                        $this->event($card, $by, 'Asked for by HR for all staff without a valid card.');
                        $this->approveNow($card, $by, null);
                        $count++;
                    }
                });
        });

        return $count;
    }

    private function approveNow(IdCard $card, User $by, ?string $note): void
    {
        $card->forceFill(['status' => IdCardStatus::Approved, 'number' => $card->number ?? ReferenceNumber::idCard(), 'decided_by' => $by->id, 'decided_at' => now(),
            'decision_note' => $note ? trim($note) : null])->save();
        $this->event($card, $by, 'Approved as '.$card->number.'; to print.'.($note ? ' '.trim($note) : ''));
    }

    /** A random code for the QR link, without letters easily mistaken for one another. */
    private function code(): string
    {
        do {
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, 31)];
            }
        } while (IdCard::where('verification_code', $code)->exists());

        return $code;
    }

    private function mustManage(User $by): void
    {
        if (! IdCardAccess::isManager($by)) {
            throw new AuthorizationException('Only HR manages ID cards.');
        }
    }

    private function event(IdCard $card, User $by, string $body): void
    {
        $card->events()->create(['user_id' => $by->id, 'kind' => 'status', 'internal' => false, 'body' => trim($body)]);
    }

    private function tell(iterable $users, User $by, string $headline, string $detail, string $route, array $params, ?string $reference): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }
}
