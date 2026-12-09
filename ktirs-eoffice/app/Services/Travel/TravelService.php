<?php

namespace App\Services\Travel;

use App\Enums\Rank;
use App\Enums\TravelStatus;
use App\Models\DiaryEntry;
use App\Models\Setting;
use App\Models\TravelDayBand;
use App\Models\TravelEvent;
use App\Models\TravelRate;
use App\Models\TravelReason;
use App\Models\TravelRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\ReferenceNumber;
use App\Support\TravelAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Travel on duty and its imprest. The traveller (or their P.A.) asks, with the purpose, destination,
 * dates and the invitation; the allowance is worked out from the rate for their grade level (a day trip
 * gets a share of it, by the kilometres covered and the reason for the trip). The head
 * of unit recommends, the ED or the EC approves. Finance & Accounts pays the advance. After the trip
 * the traveller sends the report and retires the advance with receipts; Finance accepts it once the
 * balance is refunded or reimbursed, or returns it with a query. For the EC and EDs the trip goes into
 * their diary as time away.
 */
class TravelService
{
    /** Grade level for the allowance: the staff record's, else one taken from the rank. */
    public static function gradeFor(User $traveller): int
    {
        $gl = $traveller->staffRecord?->grade_level;

        return $gl ?: match ($traveller->rank) {
            Rank::ExecutiveChairman, Rank::ExecutiveDirector => 17,
            Rank::Director => 16,
            Rank::HeadOfDepartment => 14,
            default => 8,
        };
    }

    public static function nights($from, $to): int
    {
        return max(0, (int) Carbon::parse($from)->startOfDay()->diffInDays(Carbon::parse($to)->startOfDay()));
    }

    /**
     * For a day trip within Nigeria: the share of the night rate paid (percent), from the kilometres covered
     * there and back and the reason for the trip. Null when there is no distance (trips abroad).
     */
    public static function dayShare(string $scope, ?int $distanceKm, ?TravelReason $reason): ?float
    {
        if ($scope === 'abroad' || $distanceKm === null) {
            return null;
        }
        $band = TravelDayBand::forDistance($distanceKm);

        return round(($band?->share ?? 0) * ($reason ? $reason->day_share : 100) / 100, 2);
    }

    /** The allowance: nights at the rate; a day trip (no nights) gets its share of the rate. */
    public static function allowance(float $rate, int $nights, ?float $dayShare): float
    {
        return round($nights > 0 ? $rate * $nights : $rate * ($dayShare ?? 0) / 100, 2);
    }

    /** @return array{grade_level: int, rate: float, nights: int, day_share: ?float, allowance: float, band: ?TravelRate} */
    public static function quote(User $traveller, string $scope, $from, $to, ?int $distanceKm = null, ?TravelReason $reason = null): array
    {
        $gl = self::gradeFor($traveller);
        $band = TravelRate::forGrade($gl);
        $rate = $band?->perNight($scope) ?? 0.0;
        $nights = self::nights($from, $to);
        $share = self::dayShare($scope, $distanceKm, $reason);

        return ['grade_level' => $gl, 'rate' => $rate, 'nights' => $nights, 'day_share' => $share, 'allowance' => self::allowance($rate, $nights, $share), 'band' => $band];
    }

    /**
     * @param  array{traveller_id?: ?int, purpose: string, travel_reason_id?: ?int, destination: string, distance_km?: ?int, scope: string, departs_on: string, returns_on: string,
     *     mode: string, fare?: ?float, other_costs?: ?float, other_note?: ?string, advance_requested?: ?float, document_id?: ?int}  $data
     */
    public function request(array $data, User $by, ?array $files = null): TravelRequest
    {
        $traveller = TravelAccess::travellersFor($by)->firstWhere('id', (int) ($data['traveller_id'] ?? $by->id));
        if (! $traveller) {
            throw new AuthorizationException('You may ask to travel for yourself, or for the principal you are P.A. to.');
        }
        $from = Carbon::parse($data['departs_on'])->startOfDay();
        $to = Carbon::parse($data['returns_on'])->startOfDay();
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['returns_on' => 'The return date cannot be before the departure date.']);
        }
        $clash = TravelRequest::where('traveller_id', $traveller->id)->whereNotIn('status', [TravelStatus::Rejected->value, TravelStatus::Cancelled->value])
            ->overlapping($from, $to)->first();
        if ($clash) {
            throw ValidationException::withMessages(['departs_on' => $traveller->name.' already has '.$clash->number.' ('.$clash->destination.', '.$clash->period().') at that time.']);
        }

        $reason = ! empty($data['travel_reason_id']) ? TravelReason::find($data['travel_reason_id']) : null;
        $distance = isset($data['distance_km']) && $data['distance_km'] !== '' ? (int) $data['distance_km'] : null;
        $q = self::quote($traveller, $data['scope'], $from, $to, $distance, $reason);
        $fare = round((float) ($data['fare'] ?? 0), 2);
        $other = round((float) ($data['other_costs'] ?? 0), 2);
        $estimate = round($q['allowance'] + $fare + $other, 2);
        $advance = array_key_exists('advance_requested', $data) && $data['advance_requested'] !== null && $data['advance_requested'] !== ''
            ? round((float) $data['advance_requested'], 2) : $estimate;
        if ($advance > $estimate) {
            throw ValidationException::withMessages(['advance_requested' => 'The advance cannot be more than the estimate ('.TravelRequest::naira($estimate).').']);
        }

        $approver = TravelAccess::approverFor($traveller, $data['scope'], $estimate);
        $recommender = TravelAccess::recommenderFor($traveller);
        if ($recommender && ($recommender->is($approver) || $recommender->isEc() || $recommender->isEd())) {
            $recommender = null;
        }
        $status = $recommender ? TravelStatus::Recommendation : ($approver ? TravelStatus::Approval : TravelStatus::Approved);
        $directorateId = $traveller->isPa() ? ($traveller->paTo?->directorate_id ?? $traveller->directorate_id) : $traveller->directorate_id;

        return DB::transaction(function () use ($data, $by, $files, $traveller, $from, $to, $q, $reason, $distance, $fare, $other, $estimate, $advance, $approver, $recommender, $status, $directorateId) {
            $t = TravelRequest::create([
                'number' => ReferenceNumber::travel(), 'traveller_id' => $traveller->id, 'directorate_id' => $directorateId,
                'department_id' => $traveller->department_id, 'created_by' => $by->id, 'purpose' => $data['purpose'],
                'travel_reason_id' => $reason?->id, 'destination' => $data['destination'], 'distance_km' => $distance, 'scope' => $data['scope'], 'departs_on' => $from->toDateString(),
                'returns_on' => $to->toDateString(), 'mode' => $data['mode'], 'document_id' => $data['document_id'] ?? null,
                'grade_level' => $q['grade_level'], 'rate' => $q['rate'], 'nights' => $q['nights'], 'day_share' => $q['day_share'], 'allowance' => $q['allowance'],
                'fare' => $fare, 'other_costs' => $other, 'other_note' => $data['other_note'] ?? null, 'estimate' => $estimate,
                'advance_requested' => $advance, 'status' => $status, 'recommender_id' => $recommender?->id, 'approver_id' => $approver?->id,
            ]);
            Attachments::storeMany($files, $t, $by, 'invitation');
            $this->event($t, 'requested', $by->id === $traveller->id ? null : 'Asked by '.$by->name.' for '.$traveller->name.'.', $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_requested')
                ->log('Asked to travel to '.$t->destination.' ('.$t->number.', '.$t->period().')');

            if ($status === TravelStatus::Approved) {
                $t->forceFill(['approved_by' => $traveller->id, 'approved_at' => now()])->save();
                $this->event($t, 'approved', 'No approval needed.', $by);
                $this->afterApproval($t, $by);
            } else {
                $next = $recommender ?? $approver;
                $next->notify(new OfficeNotice(($recommender ? 'To recommend: ' : 'To approve: ').'travel to '.Str::limit($t->destination, 40),
                    $traveller->name.' asks to travel to '.$t->destination.' ('.$t->period().') for '.Str::limit($t->purpose, 80)
                    .'. Estimate '.TravelRequest::naira($t->estimate).'.', 'travel.show', ['travel' => $t->id], $t->number));
            }

            return $t;
        });
    }

    public function recommend(TravelRequest $t, ?string $note, User $by): void
    {
        if (! TravelAccess::canRecommend($by, $t)) {
            throw new AuthorizationException('Only the head of unit recommends this request.');
        }
        DB::transaction(function () use ($t, $note, $by) {
            $t->forceFill(['status' => $t->approver_id ? TravelStatus::Approval : TravelStatus::Approved, 'recommended_at' => now()])->save();
            $this->event($t, 'recommended', $note, $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_recommended')->log('Recommended '.$t->number);
            if ($t->approver) {
                $t->approver->notify(new OfficeNotice('To approve: travel to '.Str::limit($t->destination, 40),
                    $t->traveller->name.' asks to travel to '.$t->destination.' ('.$t->period().'), recommended by '.$by->name
                    .'. Estimate '.TravelRequest::naira($t->estimate).'.', 'travel.show', ['travel' => $t->id], $t->number));
            } else {
                $t->forceFill(['approved_by' => $by->id, 'approved_at' => now()])->save();
                $this->afterApproval($t, $by);
            }
        });
    }

    public function approve(TravelRequest $t, ?string $note, User $by): void
    {
        if (! TravelAccess::canApprove($by, $t)) {
            throw new AuthorizationException('Only the approving officer approves this request.');
        }
        DB::transaction(function () use ($t, $note, $by) {
            $t->forceFill(['status' => TravelStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now()])->save();
            $this->event($t, 'approved', $note, $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_approved')->log('Approved '.$t->number);
            $this->afterApproval($t, $by);
        });
    }

    /** Not recommended or not approved. */
    public function reject(TravelRequest $t, string $reason, User $by): void
    {
        if (! TravelAccess::canRecommend($by, $t) && ! TravelAccess::canApprove($by, $t)) {
            throw new AuthorizationException('Only the head of unit or the approving officer may turn this request down.');
        }
        DB::transaction(function () use ($t, $reason, $by) {
            $t->forceFill(['status' => TravelStatus::Rejected, 'closing_note' => $reason])->save();
            $this->event($t, 'rejected', $reason, $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_rejected')->log('Did not approve '.$t->number.': '.$reason);
            $this->tellTraveller($t, 'Travel not approved: '.Str::limit($t->destination, 40),
                'Your request to travel to '.$t->destination.' ('.$t->period().') was not approved by '.$by->name.'. '.$reason);
        });
    }

    public function cancel(TravelRequest $t, string $reason, User $by): void
    {
        if (! TravelAccess::canCancel($by, $t)) {
            throw new AuthorizationException('This request can no longer be cancelled here. Once an advance is paid, retire it with Finance.');
        }
        $waiting = match ($t->status) {
            TravelStatus::Recommendation => collect([$t->recommender]),
            TravelStatus::Approval => collect([$t->approver]),
            default => $t->hasAdvance() ? TravelAccess::finance() : collect(),
        };
        DB::transaction(function () use ($t, $reason, $by, $waiting) {
            $t->forceFill(['status' => TravelStatus::Cancelled, 'closing_note' => $reason])->save();
            $this->event($t, 'cancelled', $reason, $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_cancelled')->log('Cancelled '.$t->number.': '.$reason);
            if ($t->diaryEntry && $t->diaryEntry->isOpen()) {
                $t->diaryEntry->update(['status' => DiaryEntry::CANCELLED, 'cancel_reason' => 'Travel cancelled: '.$reason, 'updated_by' => $by->id]);
            }
            Notification::send($waiting->filter()->reject(fn ($u) => $u->id === $by->id), new OfficeNotice('Travel cancelled: '.Str::limit($t->destination, 40),
                $t->traveller->name.'\'s travel to '.$t->destination.' ('.$t->period().') is cancelled. '.$reason, 'travel.show', ['travel' => $t->id], $t->number));
        });
    }

    public function recordAdvance(TravelRequest $t, float $amount, string $paidOn, string $reference, User $by): void
    {
        if (! TravelAccess::canPayAdvance($by, $t)) {
            throw new AuthorizationException('Only Finance & Accounts records advances, and not for their own travel.');
        }
        if ($amount <= 0 || $amount > (float) $t->estimate) {
            throw ValidationException::withMessages(['amount' => 'The advance must be more than nothing and no more than the estimate ('.TravelRequest::naira($t->estimate).').']);
        }
        DB::transaction(function () use ($t, $amount, $paidOn, $reference, $by) {
            $t->forceFill(['status' => TravelStatus::Advanced, 'advance_paid' => round($amount, 2), 'advance_paid_on' => Carbon::parse($paidOn)->toDateString(),
                'advance_reference' => $reference, 'advance_by' => $by->id])->save();
            $this->event($t, 'advance', TravelRequest::naira($amount).', '.$reference, $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_advance')->log('Paid an advance of '.TravelRequest::naira($amount).' on '.$t->number);
            $this->tellTraveller($t, 'Advance paid: '.TravelRequest::naira($amount),
                'An advance of '.TravelRequest::naira($amount).' for your travel to '.$t->destination.' was paid ('.$reference.'). Retire it within '
                .(int) Setting::get('travel_retire_days', 10).' working days of your return, by '.$t->retireBy()->format('j M Y').'.');
        });
    }

    /**
     * The report and the retirement: when they came back, what was spent, with receipts.
     *
     * @param  array{report: string, returned_on: string, actual_fare?: ?float, actual_other?: ?float}  $data
     */
    public function submitRetirement(TravelRequest $t, array $data, ?array $files, User $by): void
    {
        if (! TravelAccess::canRetire($by, $t)) {
            throw new AuthorizationException('Only the traveller retires this travel, once it has begun and any advance is paid.');
        }
        $back = Carbon::parse($data['returned_on'])->startOfDay();
        if ($back->lt($t->departs_on)) {
            throw ValidationException::withMessages(['returned_on' => 'The return date cannot be before the departure date.']);
        }
        if ($back->isFuture()) {
            throw ValidationException::withMessages(['returned_on' => 'Send the retirement once you are back.']);
        }
        $nights = self::nights($t->departs_on, $back);
        $allowance = self::allowance((float) $t->rate, $nights, $t->day_share !== null ? (float) $t->day_share : null);
        $fare = round((float) ($data['actual_fare'] ?? 0), 2);
        $other = round((float) ($data['actual_other'] ?? 0), 2);
        $total = round($allowance + $fare + $other, 2);
        $balance = round((float) ($t->advance_paid ?? 0) - $total, 2);

        DB::transaction(function () use ($t, $data, $files, $by, $back, $nights, $allowance, $fare, $other, $total, $balance) {
            $t->forceFill(['report' => $data['report'], 'returned_on' => $back->toDateString(), 'actual_nights' => $nights, 'actual_allowance' => $allowance,
                'actual_fare' => $fare, 'actual_other' => $other, 'actual_total' => $total, 'balance' => $balance, 'submitted_at' => now()])->save();
            Attachments::storeMany($files, $t, $by, 'receipt');
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_retirement')
                ->log('Sent the report and retirement for '.$t->number.' (spent '.TravelRequest::naira($total).')');

            if ($total == 0.0 && $balance == 0.0) {
                $t->forceFill(['status' => TravelStatus::Retired, 'retired_by' => $by->id, 'retired_at' => now(), 'settled_on' => today()->toDateString()])->save();
                $this->event($t, 'retired', 'Report sent; nothing to retire.', $by);

                return;
            }
            $t->forceFill(['status' => TravelStatus::Retiring])->save();
            $this->event($t, 'submitted', 'Spent '.TravelRequest::naira($total).'; '.$this->balanceText($balance).'.', $by);
            Notification::send(TravelAccess::finance()->reject(fn ($u) => $u->id === $t->traveller_id),
                new OfficeNotice('Retirement to check: '.$t->number, $t->traveller->name.' retired '.$t->number.' ('.$t->destination
                    .'): spent '.TravelRequest::naira($total).', '.$this->balanceText($balance).'.', 'travel.show', ['travel' => $t->id], $t->number));
        });
    }

    /** Finance returns the retirement for correction (a missing receipt, a wrong figure). */
    public function query(TravelRequest $t, string $reason, User $by): void
    {
        if (! TravelAccess::canSettle($by, $t)) {
            throw new AuthorizationException('Only Finance & Accounts checks retirements.');
        }
        DB::transaction(function () use ($t, $reason, $by) {
            $t->forceFill(['status' => $t->advance_paid !== null ? TravelStatus::Advanced : TravelStatus::Approved, 'submitted_at' => null])->save();
            $this->event($t, 'queried', $reason, $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_queried')->log('Returned the retirement of '.$t->number.': '.$reason);
            $this->tellTraveller($t, 'Retirement returned: '.$t->number, 'Finance & Accounts returned your retirement for '.$t->destination.'. '.$reason);
        });
    }

    /** Finance accepts the retirement: the balance refunded or reimbursed. */
    public function settle(TravelRequest $t, ?string $reference, ?string $settledOn, ?string $note, User $by): void
    {
        if (! TravelAccess::canSettle($by, $t)) {
            throw new AuthorizationException('Only Finance & Accounts accepts retirements, and not for their own travel.');
        }
        if ((float) $t->balance != 0.0 && blank($reference)) {
            throw ValidationException::withMessages(['settled_reference' => 'Give the receipt or payment reference for the '.((float) $t->balance > 0 ? 'refund' : 'reimbursement').'.']);
        }
        DB::transaction(function () use ($t, $reference, $settledOn, $note, $by) {
            $t->forceFill(['status' => TravelStatus::Retired, 'settled_reference' => $reference ?: null,
                'settled_on' => Carbon::parse($settledOn ?: today())->toDateString(), 'retired_by' => $by->id, 'retired_at' => now()])->save();
            $this->event($t, 'retired', trim($this->balanceText((float) $t->balance).($reference ? ' ('.$reference.')' : '').'. '.($note ?? '')), $by);
            activity('travel')->causedBy($by)->performedOn($t)->event('travel_retired')->log('Accepted the retirement of '.$t->number);
            $this->tellTraveller($t, 'Retired: '.$t->number, 'Your retirement for '.$t->destination.' is accepted: '.$this->balanceText((float) $t->balance).'.');
        });
    }

    // ---------------------------------------------------------------- helpers

    public function balanceText(float $balance): string
    {
        return match (true) {
            $balance > 0 => TravelRequest::naira($balance).' to refund',
            $balance < 0 => TravelRequest::naira(-$balance).' owed to the traveller',
            default => 'nothing to refund or pay',
        };
    }

    private function afterApproval(TravelRequest $t, User $by): void
    {
        $t->loadMissing('traveller');
        if ($t->approved_by !== $t->traveller_id || $t->created_by !== $t->traveller_id) {
            $this->tellTraveller($t, 'Travel approved: '.Str::limit($t->destination, 40),
                'Your travel to '.$t->destination.' ('.$t->period().') is approved.'.($t->hasAdvance() ? ' Finance & Accounts will pay the advance of '.TravelRequest::naira($t->advance_requested).'.' : ''), $by);
        }
        if ($t->hasAdvance()) {
            Notification::send(TravelAccess::finance()->reject(fn ($u) => $u->id === $t->traveller_id),
                new OfficeNotice('Advance to pay: '.$t->number, 'Pay '.TravelRequest::naira($t->advance_requested).' to '.$t->traveller->name
                    .' for travel to '.$t->destination.', leaving '.$t->departs_on->format('j M').'.', 'travel.show', ['travel' => $t->id], $t->number));
        }
        if ($t->traveller->isEc() || $t->traveller->isEd()) {
            $entry = DiaryEntry::create([
                'office_id' => $t->traveller_id, 'kind' => 'away', 'title' => 'Away: '.Str::limit($t->purpose, 120),
                'starts_at' => $t->departs_on->copy()->startOfDay(), 'ends_at' => $t->returns_on->copy()->addDay()->startOfDay(),
                'location' => $t->destination, 'notes' => 'Approved travel '.$t->number.'.', 'status' => DiaryEntry::SCHEDULED,
                'created_by' => $by->id, 'updated_by' => $by->id,
            ]);
            $t->forceFill(['diary_entry_id' => $entry->id])->save();
        }
    }

    private function tellTraveller(TravelRequest $t, string $headline, string $detail, ?User $except = null): void
    {
        $people = collect([$t->traveller, $t->creator])->filter()->unique('id')->reject(fn ($u) => $except && $u->id === $except->id);
        Notification::send($people, new OfficeNotice($headline, $detail, 'travel.show', ['travel' => $t->id], $t->number));
    }

    private function event(TravelRequest $t, string $kind, ?string $body, User $by): void
    {
        TravelEvent::create(['travel_request_id' => $t->id, 'kind' => $kind, 'body' => $body ?: null, 'user_id' => $by->id]);
    }
}
