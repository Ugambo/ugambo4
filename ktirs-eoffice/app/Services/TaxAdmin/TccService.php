<?php

namespace App\Services\TaxAdmin;

use App\Enums\AssessmentStatus;
use App\Enums\TccStatus;
use App\Models\Assessment;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\TaxCollection;
use App\Models\Taxpayer;
use App\Models\TccAdjustment;
use App\Models\TccApplication;
use App\Models\TccMinute;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use App\Support\TaxAdminAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tax clearance certificates are issued on a separate platform; here the application is file work.
 * The file is held by one person at a time and moves with minutes. The officer holding it assesses
 * the three years (figures from the records, adjusted with reasons), queries the taxpayer if needed,
 * ticks the checks and recommends it to the Director, who approves, refuses or returns it. Once
 * approved, the officer issues the certificate on the platform and records its number and date here.
 */
class TccService
{
    // ---- Who ---------------------------------------------------------------------------------

    /** The Director of the department (or the EC) approves; with no Director set, a manager does. */
    public static function canApprove(User $user): bool
    {
        $head = TaxAdminAccess::department()?->head_user_id;

        return $user->isEc() || ($head ? $head === $user->id : TaxAdminAccess::isManager($user));
    }

    /** @return Collection<int, User> */
    public static function approvers(): Collection
    {
        $head = TaxAdminAccess::department()?->head_user_id;

        return $head ? User::active()->whereKey($head)->get() : TaxAdminAccess::managers();
    }

    /** People the file can be sent to: those who work on tax administration at its office, the managers, and the heads over it. @return Collection<int, User> */
    public static function recipients(TccApplication $app): Collection
    {
        $office = RevenueCentre::find($app->revenue_centre_id);
        $heads = array_filter([
            TaxAdminAccess::department()?->head_user_id, TaxAdminAccess::department()?->supervising_ed_id,
            $office ? Directorate::whereKey($office->directorate_id)->value('head_user_id') : null,
            $office?->department_id ? Department::whereKey($office->department_id)->value('head_user_id') : null,
        ]);

        return User::active()->permission([Roles::DO_TAX_ADMIN, Roles::MANAGE_TAX_ADMIN])->get()
            ->merge(User::active()->whereKey($heads ?: [0])->get())
            ->unique('id')->filter(fn (User $u) => TaxAdminAccess::canSeeOffice($u, $app->revenue_centre_id))
            ->sortBy('name')->values();
    }

    // ---- Receiving and assessing ---------------------------------------------------------------

    /** @param UploadedFile[]|null $papers */
    public function receive(array $data, User $by, ?array $papers = null): TccApplication
    {
        $taxpayer = Taxpayer::findOrFail($data['taxpayer_id']);
        $this->mustWork($by, (int) $data['revenue_centre_id']);
        if (! TaxAdminAccess::canSeeOffice($by, $taxpayer->revenue_centre_id)) {
            throw new AuthorizationException('This taxpayer is kept by another office.');
        }
        $on = CarbonImmutable::parse($data['received_on']);
        if ($on->isAfter(today())) {
            throw ValidationException::withMessages(['received_on' => 'The date cannot be in the future.']);
        }
        if (TccApplication::open()->where('taxpayer_id', $taxpayer->id)->exists()) {
            throw ValidationException::withMessages(['taxpayer_id' => 'This taxpayer already has an application being processed.']);
        }

        $app = DB::transaction(function () use ($data, $by, $taxpayer, $on, $papers) {
            $app = TccApplication::create([
                'number' => ReferenceNumber::taxAdmin('TCA'), 'taxpayer_id' => $taxpayer->id, 'received_on' => $on, 'purpose' => $data['purpose'] ?? null,
                'revenue_centre_id' => (int) $data['revenue_centre_id'], 'status' => TccStatus::Received, 'checks' => [], 'created_by' => $by->id,
                'holder_id' => $by->id, 'held_since' => now(),
            ]);
            $last = (int) $on->year - 1;
            foreach ($this->suggestYears($taxpayer, [$last - 2, $last - 1, $last]) as $year) {
                $app->years()->create($year);
            }
            $this->minute($app, $by, 'received', null, $data['minute'] ?? null);
            Attachments::storeMany($papers, $app, $by, 'paper');

            return $app;
        });
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_received')->log('Received TCC application '.$app->number.' from '.$taxpayer->name);

        return $app;
    }

    /**
     * What the records show for each year: income and tax on the taxpayer's standing assessments
     * for the year, and the receipts linked to them or paid by the taxpayer in the year without one.
     *
     * @param  int[]  $years
     * @return array<int, array{year: int, income: float, tax_assessed: float, tax_paid: float, receipts: ?string}>
     */
    public function suggestYears(Taxpayer $taxpayer, array $years): array
    {
        $out = [];
        foreach ($years as $year) {
            $assessments = Assessment::where('taxpayer_id', $taxpayer->id)->where('year', $year)
                ->whereIn('status', [AssessmentStatus::Issued->value, AssessmentStatus::Objected->value])->get(['id', 'income', 'amount']);
            $receipts = TaxCollection::where(fn ($q) => $q->whereIn('assessment_id', $assessments->pluck('id')->all() ?: [0])
                ->orWhere(fn ($w) => $w->where('taxpayer_id', $taxpayer->id)->whereNull('assessment_id')->whereBetween('paid_on', ["{$year}-01-01", "{$year}-12-31"])))
                ->orderBy('paid_on')->get(['receipt_number', 'amount']);
            $out[] = [
                'year' => $year, 'income' => round((float) $assessments->sum('income'), 2), 'tax_assessed' => round((float) $assessments->sum('amount'), 2),
                'tax_paid' => round((float) $receipts->sum('amount'), 2), 'receipts' => $receipts->isEmpty() ? null : mb_substr($receipts->pluck('receipt_number')->join(', '), 0, 255),
            ];
        }

        return $out;
    }

    /** The assessment of the years and the checks. @param array<int, array{year:int,income:mixed,tax_assessed:mixed,tax_paid:mixed,receipts:?string}> $years */
    public function saveReview(TccApplication $app, array $years, array $checks, User $by): void
    {
        $this->mustHold($app, $by);
        if (! $app->status->inReview()) {
            throw ValidationException::withMessages(['checks' => 'This application is '.mb_strtolower($app->status->label()).'; it is no longer assessed.']);
        }
        DB::transaction(function () use ($app, $years, $checks) {
            $app->years()->delete();
            foreach ($years as $y) {
                $app->years()->create([
                    'year' => (int) $y['year'], 'income' => round((float) ($y['income'] ?? 0), 2), 'tax_assessed' => round((float) ($y['tax_assessed'] ?? 0), 2),
                    'tax_paid' => round((float) ($y['tax_paid'] ?? 0), 2), 'receipts' => $y['receipts'] ?? null,
                ]);
            }
            // Adjustments to a year no longer covered go with it
            $app->adjustments()->whereNotIn('year', array_map(fn ($y) => (int) $y['year'], $years) ?: [0])->delete();
            $app->forceFill([
                'checks' => collect(TccApplication::CHECKS)->keys()->mapWithKeys(fn ($k) => [$k => ! empty($checks[$k])])->all(),
                'status' => TccStatus::UnderReview,
            ])->save();
        });
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_assessed')->log('Saved the assessment of '.$app->number);
    }

    /** A change to a year's income, tax due or tax paid, with the reason. The figures from the records stay as they were. */
    public function adjust(TccApplication $app, array $data, User $by): TccAdjustment
    {
        $this->mustHold($app, $by);
        if (! $app->status->inReview() && $app->status !== TccStatus::Recommended) {
            throw ValidationException::withMessages(['amount' => 'The assessment can no longer be adjusted: the application is '.mb_strtolower($app->status->label()).'.']);
        }
        if (! $app->years()->where('year', (int) $data['year'])->exists()) {
            throw ValidationException::withMessages(['year' => 'That year is not covered by the application.']);
        }
        $amount = round((float) $data['amount'], 2);
        if ($amount == 0.0) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount to add, or a negative amount to take off.']);
        }

        return DB::transaction(function () use ($app, $data, $by, $amount) {
            $adjustment = $app->adjustments()->create(['year' => (int) $data['year'], 'field' => $data['field'], 'amount' => $amount, 'reason' => $data['reason'], 'user_id' => $by->id]);
            if ($app->status === TccStatus::Received) {
                $app->forceFill(['status' => TccStatus::UnderReview])->save();
            }
            $this->minute($app, $by, 'adjusted', null, $adjustment->year.' '.mb_strtolower($adjustment->fieldLabel()).' '.($amount > 0 ? '+' : '−').'₦'.number_format(abs($amount), 2).': '.$data['reason']);
            activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_adjusted')
                ->withProperties(['year' => $adjustment->year, 'field' => $adjustment->field, 'amount' => $amount, 'reason' => $data['reason']])
                ->log('Adjusted the assessment of '.$app->number);

            return $adjustment;
        });
    }

    /** @param UploadedFile[] $papers */
    public function addPapers(TccApplication $app, array $papers, User $by): void
    {
        $this->mustHold($app, $by);
        if (! $app->status->isOpen()) {
            throw ValidationException::withMessages(['papers' => 'This file is closed.']);
        }
        Attachments::storeMany($papers, $app, $by, 'paper');
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_papers')->log('Added '.count($papers).' paper(s) to '.$app->number);
    }

    // ---- Circulation ---------------------------------------------------------------------------

    /** A minute on the file without moving it. */
    public function note(TccApplication $app, string $body, User $by): void
    {
        $this->mustHold($app, $by);
        $this->minute($app, $by, 'note', null, $body);
    }

    /** Pass the file to someone, with a minute (for their advice, a check, or to take it over). */
    public function send(TccApplication $app, int $toId, string $body, User $by): void
    {
        $this->mustHold($app, $by);
        if (! $app->status->isOpen()) {
            throw ValidationException::withMessages(['to_user_id' => 'This file is closed.']);
        }
        $to = $this->recipient($app, $toId, $by);
        $this->moveTo($app, $to, $by, 'sent', $body);
        $this->tell($to, $by, 'TCC file sent to you: '.$app->taxpayer->name, $app->number.' from '.$by->name.': '.$body, $app);
    }

    /** A manager or the Director takes the file from whoever holds it. */
    public function callFor(TccApplication $app, string $body, User $by): void
    {
        if (! TaxAdminAccess::isManager($by) && ! self::canApprove($by)) {
            throw new AuthorizationException('Only a tax administration manager or the Director calls for a file.');
        }
        if (! $app->status->isOpen() || $app->holder_id === $by->id) {
            throw ValidationException::withMessages(['body' => $app->status->isOpen() ? 'You already hold this file.' : 'This file is closed.']);
        }
        $from = $app->holder;
        $this->moveTo($app, $by, $by, 'called_for', $body);
        if ($from) {
            $this->tell($from, $by, 'TCC file called for: '.$app->number, $by->name.' has called for the file of '.$app->taxpayer->name.'. '.$body, $app);
        }
    }

    public function query(TccApplication $app, string $note, User $by): void
    {
        $this->mustHold($app, $by);
        if (! in_array($app->status, [TccStatus::Received, TccStatus::UnderReview], true)) {
            throw ValidationException::withMessages(['query_note' => 'Only an application being assessed is queried.']);
        }
        $app->forceFill(['status' => TccStatus::Query, 'query_note' => $note])->save();
        $this->minute($app, $by, 'queried', null, $note);
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_queried')->log('Queried TCC application '.$app->number.': '.$note);
    }

    /** Send the assessed file to the Director for approval. */
    public function recommend(TccApplication $app, int $toId, string $body, User $by): void
    {
        $this->mustHold($app, $by);
        if ($app->status !== TccStatus::UnderReview) {
            throw ValidationException::withMessages(['checks' => 'Save the assessment (and answer any query) before recommending.']);
        }
        if (! $app->allChecked() || $app->years()->count() === 0) {
            throw ValidationException::withMessages(['checks' => 'Record the years and tick every check before recommending a certificate. If a check fails, minute it and send the file to the Director, who can refuse it.']);
        }
        $to = User::active()->find($toId);
        if (! $to || ! self::canApprove($to) || $to->is($by)) {
            throw ValidationException::withMessages(['to_user_id' => 'Send it to the Director for approval.']);
        }
        $app->forceFill(['status' => TccStatus::Recommended, 'recommended_by' => $by->id, 'recommended_at' => now()])->save();
        $this->moveTo($app, $to, $by, 'recommended', $body);
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_recommended')->log('Recommended a TCC for '.$app->number);
        $this->tell($to, $by, 'TCC to approve: '.$app->taxpayer->name, $app->number.' is recommended by '.$by->name.'. Due by '.$app->dueOn()->format('j M Y').'.', $app);
    }

    // ---- The Director's decision ---------------------------------------------------------------

    public function approve(TccApplication $app, ?string $body, User $by): void
    {
        $this->mustDecide($app, $by);
        if ($app->status !== TccStatus::Recommended) {
            throw ValidationException::withMessages(['status' => 'Only a recommended application is approved.']);
        }
        $officer = $this->officerOf($app);
        $app->forceFill(['status' => TccStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now(), 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->moveTo($app, $officer ?? $by, $by, 'approved', $body ?: 'Approved. Issue the certificate on the platform and record its number.');
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_approved')->log('Approved the TCC of '.$app->taxpayer->name.' ('.$app->number.')');
        if ($officer && ! $officer->is($by)) {
            $this->tell($officer, $by, 'TCC approved: '.$app->taxpayer->name, 'Issue the certificate on the platform for '.$app->number.' and record its number.', $app);
        }
    }

    /** Back for more work, with the Director's minute. */
    public function sendBack(TccApplication $app, ?int $toId, string $body, User $by): void
    {
        $this->mustDecide($app, $by);
        if ($app->status !== TccStatus::Recommended) {
            throw ValidationException::withMessages(['body' => 'Only a recommended application is returned.']);
        }
        $to = $toId ? $this->recipient($app, $toId, $by) : ($this->officerOf($app) ?? throw ValidationException::withMessages(['to_user_id' => 'Choose who it goes back to.']));
        $app->forceFill(['status' => TccStatus::UnderReview])->save();
        $this->moveTo($app, $to, $by, 'returned', $body);
        $this->tell($to, $by, 'TCC file returned: '.$app->number, $by->name.': '.$body, $app);
    }

    public function refuse(TccApplication $app, string $reason, User $by): void
    {
        $this->mustDecide($app, $by);
        if (! $app->status->isOpen() || $app->status === TccStatus::Approved) {
            throw ValidationException::withMessages(['refusal_reason' => 'This application is already decided.']);
        }
        $officer = $this->officerOf($app);
        $app->forceFill(['status' => TccStatus::Refused, 'refusal_reason' => $reason, 'decided_by' => $by->id, 'decided_at' => now(), 'holder_id' => null, 'held_since' => null])->save();
        $this->minute($app, $by, 'refused', null, $reason);
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_refused')->withProperties(['reason' => $reason])->log('Refused TCC application '.$app->number.': '.$reason);
        if ($officer && ! $officer->is($by)) {
            $this->tell($officer, $by, 'TCC refused: '.$app->number, 'Inform '.$app->taxpayer->name.': '.$reason, $app);
        }
    }

    // ---- The certificate issued on the platform --------------------------------------------------

    /** The number and dates of the certificate issued on the separate platform, and a copy if scanned. The file then closes. */
    public function recordIssued(TccApplication $app, array $data, ?UploadedFile $copy, User $by): void
    {
        $this->mustHold($app, $by);
        if ($app->status !== TccStatus::Approved) {
            throw ValidationException::withMessages(['tcc_number' => 'The certificate is recorded once the Director has approved the application.']);
        }
        $number = trim((string) $data['tcc_number']);
        if (TccApplication::where('tcc_number', $number)->whereKeyNot($app->id)->exists()) {
            throw ValidationException::withMessages(['tcc_number' => 'That certificate number is already recorded.']);
        }
        $issued = CarbonImmutable::parse($data['issued_on']);
        if ($issued->isAfter(today()) || $issued->lt($app->received_on)) {
            throw ValidationException::withMessages(['issued_on' => 'The date of issue must be between the date received and today.']);
        }
        $expires = filled($data['expires_on'] ?? null) ? CarbonImmutable::parse($data['expires_on']) : $issued->endOfYear();
        if ($expires->lt($issued)) {
            throw ValidationException::withMessages(['expires_on' => 'The certificate cannot expire before it is issued.']);
        }
        DB::transaction(function () use ($app, $by, $number, $issued, $expires, $copy) {
            $app->forceFill([
                'status' => TccStatus::Issued, 'tcc_number' => $number, 'issued_on' => $issued, 'expires_on' => $expires,
                'recorded_by' => $by->id, 'holder_id' => null, 'held_since' => null,
            ])->save();
            $this->minute($app, $by, 'recorded', null, 'Certificate '.$number.' issued on the platform on '.$issued->format('j M Y').', valid to '.$expires->format('j M Y').'.');
            if ($copy) {
                Attachments::store($copy, $app, $by, 'tcc_copy');
            }
        });
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_issued')->log('Recorded TCC '.$number.' issued to '.$app->taxpayer->name);
    }

    // ---- Helpers -------------------------------------------------------------------------------

    private function moveTo(TccApplication $app, User $to, User $by, string $action, ?string $body): void
    {
        $app->forceFill(['holder_id' => $to->id, 'held_since' => now()])->save();
        $this->minute($app, $by, $action, $to->is($by) ? null : $to, $body);
    }

    private function minute(TccApplication $app, User $by, string $action, ?User $to, ?string $body): TccMinute
    {
        return $app->minutes()->create(['user_id' => $by->id, 'action' => $action, 'to_user_id' => $to?->id, 'body' => filled($body) ? $body : null]);
    }

    private function recipient(TccApplication $app, int $toId, User $by): User
    {
        $to = self::recipients($app)->firstWhere('id', $toId);
        if (! $to || $to->is($by)) {
            throw ValidationException::withMessages(['to_user_id' => 'Choose someone who works on this office\'s tax administration.']);
        }

        return $to;
    }

    /** The officer who works the file: who recommended it, or else who received it. */
    private function officerOf(TccApplication $app): ?User
    {
        return User::active()->find($app->recommended_by ?? $app->created_by) ?? User::active()->find($app->created_by);
    }

    private function tell(User $to, User $by, string $headline, string $detail, TccApplication $app): void
    {
        if (! $to->is($by)) {
            $to->notify(new OfficeNotice($headline, $detail, 'tax-admin.tcc.show', [$app->id], 'Tax Administration'));
        }
    }

    private function mustHold(TccApplication $app, User $by): void
    {
        if ($app->holder_id !== $by->id) {
            throw new AuthorizationException($app->holder ? 'The file is with '.$app->holder->name.'.' : 'This file is closed.');
        }
    }

    private function mustDecide(TccApplication $app, User $by): void
    {
        if (! self::canApprove($by)) {
            throw new AuthorizationException('Only the Director approves or refuses a TCC application.');
        }
        $this->mustHold($app, $by);
    }

    private function mustWork(User $by, ?int $office): void
    {
        if (! TaxAdminAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on tax administration at this office.');
        }
    }
}
