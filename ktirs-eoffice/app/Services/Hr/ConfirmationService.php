<?php

namespace App\Services\Hr;

use App\Enums\AppraisalStatus;
use App\Enums\AttendanceStatus;
use App\Enums\ConfirmationStatus;
use App\Enums\DisciplineStatus;
use App\Enums\HistoryKind;
use App\Models\Appraisal;
use App\Models\AttendanceDay;
use App\Models\Confirmation;
use App\Models\DisciplinaryCase;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\AppraisalAccess;
use App\Support\ConfirmationAccess;
use App\Support\HrAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Confirmation of appointment. An officer falls due a set number of months after first appointment.
 * HR asks the officer's head for a report (four factors scored 1 to 5, comments and a
 * recommendation), then recommends to the approver, who confirms the appointment, extends
 * probation or does not confirm. Confirmation sets the date on the staff record and adds it to
 * the officer's history; an extension starts a new confirmation for the extended period.
 */
class ConfirmationService
{
    /** Officers in service, not yet confirmed and with no confirmation running, falling due within the notice period. */
    public function dueQuery(): Builder
    {
        $months = (int) Setting::get('hr_probation_months', 24);
        $cutoff = today()->addDays((int) Setting::get('hr_confirmation_notice_days', 60))->subMonthsNoOverflow($months)->toDateString();

        return StaffRecord::inService()->whereNotNull('date_of_first_appointment')->whereNull('date_of_confirmation')
            ->where('date_of_first_appointment', '<=', $cutoff)
            ->whereDoesntHave('confirmations', fn ($q) => $q->whereIn('status', ConfirmationStatus::openValues())->orWhere('decision', 'not_confirm'));
    }

    public static function dueOn(StaffRecord $staff): ?CarbonImmutable
    {
        return $staff->date_of_first_appointment
            ? CarbonImmutable::parse($staff->date_of_first_appointment)->addMonthsNoOverflow((int) Setting::get('hr_probation_months', 24)) : null;
    }

    /** HR opens the confirmation and asks the head (the officer's immediate head unless HR names another) for the report. */
    public function open(StaffRecord $staff, ?int $reporterId, User $by): Confirmation
    {
        $this->mustHr($by);
        if ($staff->date_of_confirmation) {
            throw ValidationException::withMessages(['staff_record_id' => $staff->displayName().' is already confirmed.']);
        }
        if (! $staff->date_of_first_appointment) {
            throw ValidationException::withMessages(['staff_record_id' => 'Enter the date of first appointment on the staff record first.']);
        }
        if ($staff->confirmations()->open()->exists()) {
            throw ValidationException::withMessages(['staff_record_id' => 'A confirmation is already running for '.$staff->displayName().'.']);
        }
        $reporter = $this->reporter($staff, $reporterId);
        $c = DB::transaction(function () use ($staff, $reporter, $by) {
            $c = Confirmation::create([
                'number' => ReferenceNumber::confirmation(), 'staff_record_id' => $staff->id, 'user_id' => $staff->user_id,
                'appointed_on' => $staff->date_of_first_appointment, 'due_on' => self::dueOn($staff)->toDateString(),
                'status' => ConfirmationStatus::Due, 'created_by' => $by->id,
            ]);
            $this->event($c, $by, 'Opened: due for confirmation on '.$c->due_on->format('j M Y').'.');
            $this->askForReport($c, $reporter, $by);

            return $c;
        });
        $this->log($c, $by, 'confirmation_opened', 'Opened confirmation '.$c->number.' for '.$staff->displayName());

        return $c;
    }

    /** Opens a confirmation for everyone on the due list whose head is known. @return array{int, int} opened, skipped */
    public function openAllDue(User $by): array
    {
        $this->mustHr($by);
        $opened = $skipped = 0;
        foreach ($this->dueQuery()->with('department', 'directorate')->get() as $staff) {
            if (! HrAccess::immediateHead($staff)) {
                $skipped++;

                continue;
            }
            $this->open($staff, null, $by);
            $opened++;
        }

        return [$opened, $skipped];
    }

    /** Asks for the report on a confirmation that is due (a new one after an extension), or names a different head. */
    public function requestReport(Confirmation $c, ?int $reporterId, User $by): void
    {
        $this->mustHr($by);
        if (! in_array($c->status, [ConfirmationStatus::Due, ConfirmationStatus::ReportRequested], true)) {
            throw ValidationException::withMessages(['reporter_id' => 'The report is already in.']);
        }
        $reporter = $this->reporter($c->staff, $reporterId);
        $changing = $c->status === ConfirmationStatus::ReportRequested;
        DB::transaction(fn () => $this->askForReport($c, $reporter, $by, $changing));
        $this->log($c, $by, 'confirmation_reporter', 'Asked '.$reporter->name.' for the report on '.$c->number);
    }

    /** @param array{scores: array<string, int>, report: string, head_recommendation: string} $data */
    public function report(Confirmation $c, array $data, User $by): void
    {
        if (! ConfirmationAccess::canReport($by, $c)) {
            throw new AuthorizationException('Only the head asked for the report writes it.');
        }
        $scores = [];
        foreach (array_keys(Confirmation::FACTORS) as $f) {
            $v = (int) ($data['scores'][$f] ?? 0);
            if ($v < 1 || $v > 5) {
                throw ValidationException::withMessages(['scores.'.$f => 'Score every factor from 1 to 5.']);
            }
            $scores[$f] = $v;
        }
        DB::transaction(function () use ($c, $scores, $data, $by) {
            $c->forceFill(['scores' => $scores, 'report' => $data['report'], 'head_recommendation' => $data['head_recommendation'],
                'status' => ConfirmationStatus::Reported, 'reported_at' => now()])->save();
            $this->event($c, $by, 'Report sent: average '.number_format($c->averageScore(), 2).'; recommends: '.mb_strtolower($c->outcomeLabel($c->head_recommendation)).'.');
        });
        $this->log($c, $by, 'confirmation_reported', 'Sent the confirmation report on '.$c->staff?->displayName());
        $this->tell(AppraisalAccess::managers(), $by, 'Confirmation report in: '.$c->staff?->displayName(),
            $by->name.' recommends: '.mb_strtolower($c->outcomeLabel($c->head_recommendation)).'. Make HR\'s recommendation.', $c);
    }

    /** @param array{hr_recommendation: string, hr_note?: ?string, extend_months?: ?int} $data */
    public function recommend(Confirmation $c, array $data, User $by): void
    {
        $this->mustHr($by);
        if ($c->status !== ConfirmationStatus::Reported) {
            throw ValidationException::withMessages(['hr_recommendation' => 'HR recommends once the head\'s report is in.']);
        }
        $months = $data['hr_recommendation'] === 'extend' ? (int) ($data['extend_months'] ?? Setting::get('hr_confirmation_extension_months', 6)) : null;
        if ($data['hr_recommendation'] !== 'confirm' && empty($data['hr_note'])) {
            throw ValidationException::withMessages(['hr_note' => 'Give the reasons.']);
        }
        DB::transaction(function () use ($c, $data, $months, $by) {
            $c->forceFill(['hr_recommendation' => $data['hr_recommendation'], 'hr_note' => $data['hr_note'] ?? null, 'extend_months' => $months,
                'recommended_by' => $by->id, 'recommended_at' => now(), 'status' => ConfirmationStatus::Recommended])->save();
            $this->event($c, $by, 'HR recommends: '.mb_strtolower($c->outcomeLabel($c->hr_recommendation)).($months ? ' by '.$months.' months' : '').($c->hr_note ? '. '.$c->hr_note : '.'));
        });
        $this->log($c, $by, 'confirmation_recommended', 'Recommended on confirmation '.$c->number);
        $this->tell([ConfirmationAccess::approver()], $by, 'Confirmation of appointment for your decision: '.$c->staff?->displayName(),
            'HR recommends: '.mb_strtolower($c->outcomeLabel($c->hr_recommendation)).'.', $c);
    }

    /** @param array{decision: string, decision_note?: ?string, effective_on?: ?string, extend_months?: ?int} $data */
    public function decide(Confirmation $c, array $data, User $by): ?Confirmation
    {
        if (! ConfirmationAccess::isApprover($by)) {
            throw new AuthorizationException('Only '.ConfirmationAccess::approverTitle().' decides confirmation of appointment.');
        }
        if ($c->status !== ConfirmationStatus::Recommended) {
            throw ValidationException::withMessages(['decision' => 'This confirmation is not waiting for a decision.']);
        }
        if ($c->staff?->user_id === $by->id) {
            throw new AuthorizationException('Nobody decides their own confirmation.');
        }
        $decision = $data['decision'];
        if ($decision !== 'confirm' && empty($data['decision_note'])) {
            throw ValidationException::withMessages(['decision_note' => 'Give the reasons; they go in the letter.']);
        }
        $effective = CarbonImmutable::parse($data['effective_on'] ?? $c->due_on);
        $months = $decision === 'extend' ? max(1, (int) ($data['extend_months'] ?? $c->extend_months ?? Setting::get('hr_confirmation_extension_months', 6))) : null;

        $next = DB::transaction(function () use ($c, $decision, $data, $effective, $months, $by) {
            $c->forceFill(['decision' => $decision, 'decision_note' => $data['decision_note'] ?? null, 'effective_on' => $effective->toDateString(),
                'extend_months' => $months ?? $c->extend_months, 'decided_by' => $by->id, 'decided_at' => now(), 'status' => ConfirmationStatus::Decided,
                'letter_number' => $c->number])->save();
            $staff = $c->staff;
            $next = null;
            if ($decision === 'confirm') {
                $staff->forceFill(['date_of_confirmation' => $effective->toDateString()])->save();
                $staff->history()->create(['kind' => HistoryKind::Status, 'event_date' => $effective->toDateString(), 'title' => 'Appointment confirmed',
                    'details' => 'Confirmed by '.ConfirmationAccess::approverTitle().' with effect from '.$effective->format('j F Y').'.', 'reference' => $c->number, 'recorded_by' => $by->id]);
            } elseif ($decision === 'extend') {
                $staff->history()->create(['kind' => HistoryKind::Status, 'event_date' => $effective->toDateString(), 'title' => 'Probation extended by '.$months.' months',
                    'details' => $data['decision_note'] ?? null, 'reference' => $c->number, 'recorded_by' => $by->id]);
                $next = Confirmation::create([
                    'number' => ReferenceNumber::confirmation(), 'staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'appointed_on' => $c->appointed_on,
                    'due_on' => $effective->addMonthsNoOverflow($months)->toDateString(), 'status' => ConfirmationStatus::Due,
                    'extensions' => $c->extensions + 1, 'created_by' => $by->id,
                ]);
                $this->event($next, $by, 'Opened after probation was extended under '.$c->number.'. Due on '.$next->due_on->format('j M Y').'.');
            } else {
                $staff->history()->create(['kind' => HistoryKind::Status, 'event_date' => $effective->toDateString(), 'title' => 'Appointment not confirmed',
                    'details' => $data['decision_note'] ?? null, 'reference' => $c->number, 'recorded_by' => $by->id]);
            }
            $this->event($c, $by, 'Decided: '.mb_strtolower($c->decisionLabel()).($months ? ' by '.$months.' months' : '').' with effect from '.$effective->format('j M Y')
                .($c->decision_note ? '. '.$c->decision_note : '.'));

            return $next;
        });
        $this->log($c, $by, 'confirmation_decided', 'Decided confirmation '.$c->number.': '.$c->decisionLabel());
        $this->tell(AppraisalAccess::managers()->push($c->reporter), $by, 'Confirmation decided: '.$c->staff?->displayName(), $c->decisionLabel().'.', $c);
        $this->tell([$c->user], $by, 'Your confirmation of appointment', $c->decisionLabel().'. Your letter is in My HR record.', $c);

        return $next;
    }

    public function cancel(Confirmation $c, string $reason, User $by): void
    {
        $this->mustHr($by);
        if (! $c->status->isOpen()) {
            throw ValidationException::withMessages(['reason' => 'This confirmation is already finished.']);
        }
        $c->forceFill(['status' => ConfirmationStatus::Cancelled])->save();
        $this->event($c, $by, 'Cancelled: '.$reason);
        $this->log($c, $by, 'confirmation_cancelled', 'Cancelled confirmation '.$c->number);
    }

    /** What HR and the approver weigh beside the report: appraisals, discipline and attendance in the last year. */
    public function evidence(Confirmation $c): array
    {
        $staff = $c->staff;
        $appraisals = Appraisal::where('staff_record_id', $staff->id)->where('status', AppraisalStatus::Completed->value)->whereNotNull('score')
            ->with('cycle')->get()->sortByDesc(fn ($a) => $a->cycle?->year)->take(3)->values();
        $cases = DisciplinaryCase::where('staff_record_id', $staff->id)->get();
        $from = today()->subYear()->toDateString();
        $days = AttendanceDay::where('staff_record_id', $staff->id)->where('work_date', '>=', $from)->get(['status']);

        return [
            'appraisals' => $appraisals->map(fn ($a) => ['year' => $a->cycle?->year, 'score' => (float) $a->score])->all(),
            'openCases' => $cases->whereNotIn('status', [DisciplineStatus::Closed, DisciplineStatus::Withdrawn])->count(),
            'closedCases' => $cases->where('status', DisciplineStatus::Closed)->count(),
            'attendance' => $days->isEmpty() ? null : [
                'days' => $days->count(), 'late' => $days->where('status', AttendanceStatus::Late)->count(), 'absent' => $days->where('status', AttendanceStatus::Absent)->count(),
            ],
        ];
    }

    private function askForReport(Confirmation $c, User $reporter, User $by, bool $changing = false): void
    {
        $due = WorkingDays::add(today(), (int) Setting::get('hr_confirmation_report_days', 10));
        $c->forceFill(['reporter_id' => $reporter->id, 'status' => ConfirmationStatus::ReportRequested, 'report_requested_at' => now(), 'report_due_on' => $due->toDateString()])->save();
        $this->event($c, $by, ($changing ? 'Report now asked of ' : 'Report asked of ').$reporter->name.', by '.$due->format('j M Y').'.');
        $this->tell([$reporter], $by, 'Confirmation report needed: '.$c->staff?->displayName(),
            'Their probation ends on '.$c->due_on->format('j M Y').'. Score their conduct, work, attendance and relations, and recommend, by '.$due->format('l j M Y').'.', $c);
    }

    private function reporter(StaffRecord $staff, ?int $reporterId): User
    {
        $reporter = $reporterId ? User::active()->find($reporterId) : HrAccess::immediateHead($staff);
        if (! $reporter) {
            throw ValidationException::withMessages(['reporter_id' => 'No head is recorded for '.$staff->displayName().'. Choose who writes the report.']);
        }
        if ($reporter->id === $staff->user_id) {
            throw ValidationException::withMessages(['reporter_id' => 'The officer cannot report on themselves.']);
        }

        return $reporter;
    }

    private function mustHr(User $by): void
    {
        if (! ConfirmationAccess::isHr($by)) {
            throw new AuthorizationException('Only Human Capital Management does this.');
        }
    }

    private function event(Confirmation $c, User $by, string $body): void
    {
        $c->events()->create(['user_id' => $by->id, 'body' => $body]);
    }

    private function log(Confirmation $c, User $by, string $event, string $text): void
    {
        activity('confirmation')->causedBy($by)->performedOn($c)->event($event)->withProperties(['number' => $c->number, 'ip' => request()?->ip()])->log($text);
    }

    private function tell(iterable $users, User $by, string $headline, string $detail, Confirmation $c): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, 'hr.confirmations.show', [$c->id], $c->number));
        }
    }
}
