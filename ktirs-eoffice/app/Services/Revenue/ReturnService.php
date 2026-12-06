<?php

namespace App\Services\Revenue;

use App\Enums\ReturnStatus;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\TaxHead;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\Roles;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Monthly collection returns: the office prepares it, the Area Revenue
 * Controller (or Director) submits it, the Director of Field Operations
 * verifies an area office's return, and Revenue Accounting accepts it or
 * queries it back. Every step is recorded and the next person is notified.
 */
class ReturnService
{
    /** The office's return for a month: the existing one, or a new draft. */
    public function open(RevenueCentre $centre, int $year, int $month, User $by): RevenueReturn
    {
        $this->assertPeriod($year, $month);
        $this->assertCanPrepare($by, $centre);

        return RevenueReturn::firstOrCreate(
            ['revenue_centre_id' => $centre->id, 'year' => $year, 'month' => $month],
            ['reference' => RevenueReturn::referenceFor($centre, $year, $month), 'status' => ReturnStatus::Draft, 'prepared_by' => $by->id],
        );
    }

    /**
     * Saves the figures while the return is with the office.
     *
     * @param  array<int, array{collected?: mixed, banked?: mixed, receipts?: mixed, note?: ?string}>  $lines  keyed by tax head id
     */
    public function save(RevenueReturn $return, array $lines, ?string $remarks, User $by, ?array $files = null): RevenueReturn
    {
        $return->loadMissing('centre');
        $this->assertCanPrepare($by, $return->centre);
        if (! $return->status->isWithOffice()) {
            throw ValidationException::withMessages(['return' => 'This return has been sent and can no longer be changed by the office.']);
        }
        $heads = TaxHead::whereIn('id', array_keys($lines))->pluck('id')->all();

        DB::transaction(function () use ($return, $lines, $heads, $remarks, $by, $files) {
            $return->lines()->delete();
            foreach ($lines as $headId => $line) {
                $collected = round((float) ($line['collected'] ?? 0), 2);
                $banked = round((float) ($line['banked'] ?? 0), 2);
                $note = trim((string) ($line['note'] ?? '')) ?: null;
                if (! in_array((int) $headId, $heads, true) || ($collected == 0 && $banked == 0 && ! $note)) {
                    continue;
                }
                $return->lines()->create([
                    'tax_head_id' => $headId, 'collected' => $collected, 'banked' => $banked, 'note' => $note,
                    'receipts' => ($line['receipts'] ?? '') === '' ? null : (int) $line['receipts'],
                ]);
            }
            $return->forceFill([
                'remarks' => $remarks,
                'total_collected' => $return->lines()->sum('collected'),
                'total_banked' => $return->lines()->sum('banked'),
                'prepared_by' => $return->prepared_by ?? $by->id,
            ])->save();
            Attachments::storeMany($files, $return, $by, 'evidence');
            if (! $return->steps()->exists()) {
                $return->steps()->create(['action' => 'prepared', 'user_id' => $by->id]);
            }
        });

        return $return->fresh(['lines']);
    }

    /** The Controller (or Director) certifies and sends it. */
    public function submit(RevenueReturn $return, User $by): RevenueReturn
    {
        $return->loadMissing('centre.unit.head', 'centre.directorate.head');
        if (! $this->maySubmit($by, $return)) {
            throw new AuthorizationException('Only the Area Revenue Controller or the Director submits the return.');
        }
        if (! $return->status->isWithOffice()) {
            throw ValidationException::withMessages(['return' => 'This return has already been sent.']);
        }
        if (! $return->lines()->exists()) {
            throw ValidationException::withMessages(['return' => 'Enter the amounts collected before submitting.']);
        }
        $wasQueried = $return->status === ReturnStatus::Queried;
        $verifier = $return->centre->verifier();
        $toVerify = $verifier && ! $verifier->is($by);

        $return->forceFill([
            'status' => $toVerify ? ReturnStatus::Submitted : ReturnStatus::Verified,
            'submitted_by' => $by->id, 'submitted_at' => now(),
            'verified_by' => $toVerify ? null : $by->id, 'verified_at' => $toVerify ? null : now(),
        ])->save();
        $this->step($return, 'submitted', $by, $wasQueried ? 'Resubmitted after the query.' : null);

        $headline = 'Collection return '.($wasQueried ? 'resubmitted' : 'submitted').': '.$return->centre->name;
        $toVerify
            ? $this->notify([$verifier], $headline, $return->periodLabel().': please verify it.', $return)
            : $this->notify($this->accountants(), $headline, $return->periodLabel().': please check and accept it.', $return);

        return $return;
    }

    /** The Director of Field Operations confirms an area office's return. */
    public function verify(RevenueReturn $return, User $by, ?string $note): RevenueReturn
    {
        if (! $this->mayVerify($by, $return)) {
            throw new AuthorizationException('You do not verify this return.');
        }
        $return->forceFill(['status' => ReturnStatus::Verified, 'verified_by' => $by->id, 'verified_at' => now()])->save();
        $this->step($return, 'verified', $by, $note);
        $this->notify($this->accountants(), 'Collection return verified: '.$return->centre->name, $return->periodLabel().': please check and accept it.', $return);

        return $return;
    }

    /** Sends it back to the office with what to correct. */
    public function query(RevenueReturn $return, User $by, string $note): RevenueReturn
    {
        if (! $this->mayQuery($by, $return)) {
            throw new AuthorizationException('You cannot query this return.');
        }
        $return->forceFill(['status' => ReturnStatus::Queried, 'query_note' => $note, 'queried_at' => now()])->save();
        $this->step($return, 'queried', $by, $note);
        $this->notify($this->officeContacts($return), 'Collection return queried: '.$return->centre->name, $return->periodLabel().': '.$note, $return);

        return $return;
    }

    /** Revenue Accounting accepts it: its figures now count in the reports. */
    public function accept(RevenueReturn $return, User $by, ?string $note): RevenueReturn
    {
        if (! $this->mayAccept($by, $return)) {
            throw new AuthorizationException('You cannot accept this return.');
        }
        $return->forceFill(['status' => ReturnStatus::Accepted, 'accepted_by' => $by->id, 'accepted_at' => now()])->save();
        $this->step($return, 'accepted', $by, $note);
        $this->notify($this->officeContacts($return), 'Collection return accepted: '.$return->centre->name, $return->periodLabel().' has been accepted by Revenue Accounting.', $return);

        return $return;
    }

    /** Revenue Accounting reopens an accepted return for correction. */
    public function reopen(RevenueReturn $return, User $by, string $note): RevenueReturn
    {
        if (! $by->can(Roles::MANAGE_REVENUE) || $return->status !== ReturnStatus::Accepted) {
            throw new AuthorizationException('Only Revenue Accounting reopens an accepted return.');
        }
        $return->forceFill(['status' => ReturnStatus::Queried, 'query_note' => $note, 'queried_at' => now(), 'accepted_by' => null, 'accepted_at' => null])->save();
        $this->step($return, 'reopened', $by, $note);
        $this->notify($this->officeContacts($return), 'Collection return reopened: '.$return->centre->name, $return->periodLabel().': '.$note, $return);

        return $return;
    }

    public function mayPrepare(User $user, RevenueCentre $centre): bool
    {
        return $centre->is_active && ($centre->hasMember($user) || (bool) $centre->submitter()?->is($user));
    }

    public function maySubmit(User $user, RevenueReturn $return): bool
    {
        return $return->status->isWithOffice() && (bool) $return->centre->submitter()?->is($user);
    }

    public function mayVerify(User $user, RevenueReturn $return): bool
    {
        return $return->status === ReturnStatus::Submitted && (bool) $return->centre->verifier()?->is($user)
            && $return->submitted_by !== $user->id;
    }

    public function mayQuery(User $user, RevenueReturn $return): bool
    {
        return $this->mayVerify($user, $return) || ($user->can(Roles::MANAGE_REVENUE)
            && in_array($return->status, [ReturnStatus::Submitted, ReturnStatus::Verified], true) && $return->submitted_by !== $user->id);
    }

    public function mayAccept(User $user, RevenueReturn $return): bool
    {
        return $user->can(Roles::MANAGE_REVENUE) && $return->status === ReturnStatus::Verified && $return->submitted_by !== $user->id;
    }

    /** Returns waiting for $user to act: to submit, to verify, to accept. */
    public function waitingFor(User $user): Collection
    {
        $returns = RevenueReturn::with('centre.unit.head', 'centre.directorate.head')
            ->whereIn('status', [ReturnStatus::Draft->value, ReturnStatus::Queried->value, ReturnStatus::Submitted->value, ReturnStatus::Verified->value])->get();

        return $returns->filter(fn (RevenueReturn $r) => $this->maySubmit($user, $r) || $this->mayVerify($user, $r) || $this->mayAccept($user, $r))->values();
    }

    /**
     * Offices that have not sent the return for a month (draft, queried or not started).
     *
     * @return Collection<int, RevenueCentre>
     */
    public function missing(int $year, int $month): Collection
    {
        $received = RevenueReturn::where('year', $year)->where('month', $month)
            ->whereNotIn('status', [ReturnStatus::Draft->value, ReturnStatus::Queried->value])->pluck('revenue_centre_id')->all();

        return RevenueCentre::active()->whereNotIn('id', $received ?: [0])->with('unit.head', 'directorate.head')->ordered()->get();
    }

    /** Reminds offices whose return for last month is past its due date. Returns how many offices were reminded. */
    public function remindLate(): int
    {
        $last = now()->subMonthNoOverflow();
        if (now()->lte(RevenueReturn::dueDate($last->year, $last->month))) {
            return 0;
        }
        $count = 0;
        foreach ($this->missing($last->year, $last->month) as $centre) {
            if ($to = $centre->submitter()) {
                $to->notify(new OfficeNotice('Collection return overdue: '.$centre->name,
                    RevenueReturn::monthLabel($last->year, $last->month).' was due on '.RevenueReturn::dueDate($last->year, $last->month)->format('j M Y').'. Please submit it.',
                    'revenue.index'));
                $count++;
            }
        }

        return $count;
    }

    private function assertPeriod(int $year, int $month): void
    {
        $first = now()->startOfMonth();
        if ($month < 1 || $month > 12 || $year < 2000 || Carbon::create($year, $month, 1)->gt($first)) {
            throw ValidationException::withMessages(['month' => 'A return can be prepared for the current month or an earlier one.']);
        }
    }

    private function assertCanPrepare(User $user, RevenueCentre $centre): void
    {
        if (! $this->mayPrepare($user, $centre)) {
            throw new AuthorizationException('Only staff of '.$centre->name.' prepare its return.');
        }
    }

    private function step(RevenueReturn $return, string $action, User $by, ?string $note): void
    {
        $return->steps()->create(['action' => $action, 'user_id' => $by->id, 'note' => $note]);
        activity('revenue')->causedBy($by)->performedOn($return)->event('return_'.$action)
            ->withProperties(['reference' => $return->reference, 'total' => (string) $return->total_collected, 'note' => $note])
            ->log(ucfirst($action).' collection return '.$return->reference);
    }

    /** @return Collection<int, User> */
    private function accountants(): Collection
    {
        return User::active()->permission(Roles::MANAGE_REVENUE)->get();
    }

    /** @return Collection<int, User> */
    private function officeContacts(RevenueReturn $return): Collection
    {
        return collect([$return->centre->submitter(), $return->preparer, $return->submitter])->filter()->unique('id')->values();
    }

    private function notify(iterable $users, string $headline, string $detail, RevenueReturn $return): void
    {
        $users = collect($users)->filter(fn ($u) => $u && $u->is_active)->unique('id');
        if ($users->isNotEmpty()) {
            Notification::send($users, new OfficeNotice($headline, $detail, 'revenue.returns.show', ['revenueReturn' => $return->id], $return->reference));
        }
    }
}
