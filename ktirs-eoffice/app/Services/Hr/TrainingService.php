<?php

namespace App\Services\Hr;

use App\Enums\HistoryKind;
use App\Enums\NominationStatus;
use App\Enums\TrainingKind;
use App\Enums\TrainingPlanStatus;
use App\Enums\TrainingProgrammeStatus;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\TrainingNomination;
use App\Models\TrainingPlan;
use App\Models\TrainingProgramme;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\ReferenceNumber;
use App\Support\TrainingAccess;
use App\Support\WorkingDays;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The year's training plan and its programmes; nominations from the request to the report back; the training
 * record of each officer (an entry on their HR record once the report back is accepted).
 */
class TrainingService
{
    // The plan

    public function plan(int $year, User $by): TrainingPlan
    {
        $this->mustManage($by);

        return TrainingPlan::firstOrCreate(['year' => $year], ['status' => TrainingPlanStatus::Draft, 'created_by' => $by->id]);
    }

    /** @param  array<string, mixed>  $data */
    public function saveProgramme(?TrainingProgramme $programme, TrainingPlan $plan, array $data, User $by): TrainingProgramme
    {
        $this->mustManage($by);
        if ($plan->status === TrainingPlanStatus::Submitted) {
            throw ValidationException::withMessages(['title' => 'The plan is with the EC. Wait for it to be approved or returned.']);
        }
        if ($programme && ! in_array($programme->status, [TrainingProgrammeStatus::Planned, TrainingProgrammeStatus::Open], true)) {
            throw ValidationException::withMessages(['title' => 'This programme can no longer be changed.']);
        }
        if ((int) substr((string) $data['starts_on'], 0, 4) !== $plan->year) {
            throw ValidationException::withMessages(['starts_on' => 'The programme must start in '.$plan->year.'.']);
        }
        $fields = [
            'title' => trim($data['title']), 'kind' => TrainingKind::from($data['kind']), 'provider' => $data['provider'] ?? null, 'venue' => $data['venue'] ?? null,
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'places' => $data['places'] ?? null, 'cost_per_head' => $data['cost_per_head'] ?? null,
            'target' => $data['target'] ?? null, 'objectives' => $data['objectives'] ?? null, 'coordinator_id' => $data['coordinator_id'] ?? null,
        ];

        return DB::transaction(function () use ($programme, $plan, $fields, $by) {
            if ($programme) {
                $programme->update($fields);
                $this->event($programme, $by, 'Details changed.');

                return $programme;
            }
            $approved = $plan->status === TrainingPlanStatus::Approved;
            $programme = $plan->programmes()->create($fields + [
                'number' => ReferenceNumber::trainingProgramme(), 'status' => $approved ? TrainingProgrammeStatus::Open : TrainingProgrammeStatus::Planned,
                'added_after_approval' => $approved, 'created_by' => $by->id,
            ]);
            $this->event($programme, $by, $approved ? 'Added to the approved '.$plan->year.' plan; nominations open.' : 'Added to the '.$plan->year.' plan.');
            if ($approved) {
                $this->event($plan, $by, $programme->title.' added after approval.');
                $this->tell([HrAccess::chairman()], $by, 'Programme added to the approved training plan', $programme->title.' ('.$programme->dates().').', 'hr.training.programmes.show', [$programme->id], $programme->number);
            }

            return $programme;
        });
    }

    public function removeProgramme(TrainingProgramme $programme, User $by): void
    {
        $this->mustManage($by);
        if ($programme->status !== TrainingProgrammeStatus::Planned || $programme->plan->status !== TrainingPlanStatus::Draft) {
            throw ValidationException::withMessages(['programme' => 'Only a programme in a draft plan can be removed; cancel it instead.']);
        }
        $this->event($programme->plan, $by, $programme->title.' removed from the plan.');
        $programme->delete();
    }

    public function submitPlan(TrainingPlan $plan, User $by): void
    {
        $this->mustManage($by);
        if ($plan->status !== TrainingPlanStatus::Draft) {
            throw ValidationException::withMessages(['plan' => 'This plan is not a draft.']);
        }
        if (! $plan->programmes()->exists()) {
            throw ValidationException::withMessages(['plan' => 'Add the programmes before sending the plan.']);
        }
        $plan->forceFill(['status' => TrainingPlanStatus::Submitted, 'submitted_by' => $by->id, 'submitted_at' => now()])->save();
        $this->event($plan, $by, 'Sent to the Executive Chairman for approval.');
        $this->log($plan, $by, 'plan_submitted', 'Sent the '.$plan->year.' training plan for approval');
        $this->tell([HrAccess::chairman()], $by, 'Training plan '.$plan->year.' for your approval', $plan->programmes()->count().' programmes.', 'hr.training.plans.show', [$plan->id], null);
    }

    public function approvePlan(TrainingPlan $plan, ?string $note, User $by): void
    {
        if (! $by->isEc() || $plan->status !== TrainingPlanStatus::Submitted) {
            throw new AuthorizationException('This plan is not waiting for your approval.');
        }
        DB::transaction(function () use ($plan, $note, $by) {
            $plan->forceFill(['status' => TrainingPlanStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now(), 'return_note' => null])->save();
            $plan->programmes()->where('status', TrainingProgrammeStatus::Planned->value)->update(['status' => TrainingProgrammeStatus::Open->value]);
            $this->event($plan, $by, 'Approved.'.($note ? ' '.trim($note) : ''));
            $this->log($plan, $by, 'plan_approved', 'Approved the '.$plan->year.' training plan');
        });
        $heads = User::active()->whereIn('id', Directorate::whereNotNull('head_user_id')->pluck('head_user_id'))->get();
        $this->tell($heads->merge(TrainingAccess::managers()), $by, 'Training plan '.$plan->year.' approved', 'Nominate your staff for the programmes that suit them.', 'hr.training.plans.show', [$plan->id], null);
    }

    public function returnPlan(TrainingPlan $plan, string $note, User $by): void
    {
        if (! $by->isEc() || $plan->status !== TrainingPlanStatus::Submitted) {
            throw new AuthorizationException('This plan is not waiting for your approval.');
        }
        $plan->forceFill(['status' => TrainingPlanStatus::Draft, 'return_note' => trim($note)])->save();
        $this->event($plan, $by, 'Returned: '.trim($note));
        $this->tell([$plan->submitter], $by, 'Training plan '.$plan->year.' returned', trim($note), 'hr.training.plans.show', [$plan->id], null);
    }

    public function cancelProgramme(TrainingProgramme $programme, string $note, User $by): void
    {
        $this->mustManage($by);
        if (! in_array($programme->status, [TrainingProgrammeStatus::Planned, TrainingProgrammeStatus::Open], true)) {
            throw ValidationException::withMessages(['note' => 'This programme can no longer be cancelled.']);
        }
        $affected = $programme->nominations()->whereIn('status', [NominationStatus::Requested->value, NominationStatus::Nominated->value, NominationStatus::Approved->value])->get();
        DB::transaction(function () use ($programme, $note, $by, $affected) {
            $programme->forceFill(['status' => TrainingProgrammeStatus::Cancelled, 'cancel_note' => trim($note)])->save();
            foreach ($affected as $n) {
                $n->forceFill(['status' => NominationStatus::Withdrawn, 'decision_note' => 'Programme cancelled.'])->save();
            }
            $this->event($programme, $by, 'Cancelled: '.trim($note));
            $this->log($programme, $by, 'programme_cancelled', 'Cancelled '.$programme->number);
        });
        $this->tell($affected->map->user, $by, 'Training cancelled: '.$programme->title, trim($note), 'hr.training.programmes.show', [$programme->id], $programme->number);
    }

    // Nominations

    /** An officer asks to attend; their head recommends (Directors and above go straight to HR). */
    public function request(TrainingProgramme $programme, ?string $reason, User $by): TrainingNomination
    {
        $staff = $by->staffRecord ?? throw ValidationException::withMessages(['reason' => 'You have no HR record. Ask HR to record you first.']);
        $this->mustBeOpen($programme);
        $head = HrAccess::immediateHead($staff);
        $n = $this->place($programme, $staff, $by, $reason, $head ? NominationStatus::Requested : NominationStatus::Nominated, $head);
        $this->event($n, $by, 'Asked to attend.'.($head ? ' With '.$head->name.' to recommend.' : ' With HR to approve.'));
        $head ? $this->tell([$head], $by, 'Training request to recommend', $staff->displayName().': '.$programme->title.'.', 'hr.training.nominations.show', [$n->id], $programme->number)
            : $this->tell(TrainingAccess::managers(), $by, 'Training request to approve', $staff->displayName().': '.$programme->title.'.', 'hr.training.nominations.show', [$n->id], $programme->number);

        return $n;
    }

    /** A head nominates one of their staff (HR approves); HR's own nomination is approved at once. */
    public function nominate(TrainingProgramme $programme, StaffRecord $staff, ?string $reason, User $by): TrainingNomination
    {
        if (! TrainingAccess::canNominate($by, $staff)) {
            throw new AuthorizationException('You can nominate only the staff of the units you head.');
        }
        $this->mustBeOpen($programme);
        $hr = TrainingAccess::isManager($by);
        if ($hr) {
            $this->mustHavePlace($programme);
        }
        $n = $this->place($programme, $staff, $by, $reason, $hr ? NominationStatus::Approved : NominationStatus::Nominated, null);
        $n->forceFill($hr ? ['decided_by' => $by->id, 'decided_at' => now()] : ['recommended_by' => $by->id, 'recommended_at' => now()])->save();
        $this->event($n, $by, $hr ? 'Nominated and approved by HR.' : 'Nominated by '.$by->name.'. With HR to approve.');
        $this->tell([$n->user], $by, $hr ? 'You are to attend training' : 'You have been nominated for training',
            $programme->title.', '.$programme->dates().'.', 'hr.training.nominations.show', [$n->id], $programme->number);
        if (! $hr) {
            $this->tell(TrainingAccess::managers(), $by, 'Training nomination to approve', $staff->displayName().': '.$programme->title.'.', 'hr.training.nominations.show', [$n->id], $programme->number);
        }

        return $n;
    }

    public function recommend(TrainingNomination $n, bool $yes, ?string $note, User $by): void
    {
        if (! TrainingAccess::canRecommend($by, $n)) {
            throw new AuthorizationException('This request is not waiting for your recommendation.');
        }
        if (! $yes && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say why it is not recommended.']);
        }
        $n->forceFill($yes ? ['status' => NominationStatus::Nominated, 'recommended_by' => $by->id, 'recommended_at' => now()]
            : ['status' => NominationStatus::Declined, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => trim((string) $note)])->save();
        $this->event($n, $by, ($yes ? 'Recommended. With HR to approve.' : 'Not recommended.').($note ? ' '.trim($note) : ''));
        $yes ? $this->tell(TrainingAccess::managers(), $by, 'Training request to approve', $n->staff->displayName().': '.$n->programme->title.'.', 'hr.training.nominations.show', [$n->id], $n->programme->number)
            : $this->tell([$n->user], $by, 'Training request not recommended', $n->programme->title.': '.trim((string) $note), 'hr.training.nominations.show', [$n->id], $n->programme->number);
    }

    public function decide(TrainingNomination $n, bool $approve, ?string $note, User $by): void
    {
        if (! TrainingAccess::canDecide($by, $n)) {
            throw new AuthorizationException('This nomination is not waiting for HR.');
        }
        if ($approve) {
            $this->mustBeOpen($n->programme);
            $this->mustHavePlace($n->programme);
        } elseif (! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say why it is not approved.']);
        }
        $n->forceFill(['status' => $approve ? NominationStatus::Approved : NominationStatus::Declined, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ? trim($note) : null])->save();
        $this->event($n, $by, ($approve ? 'Approved to attend.' : 'Not approved.').($note ? ' '.trim($note) : ''));
        $this->tell([$n->user, $n->recommender, $n->requester], $by, $approve ? 'Approved to attend training' : 'Training not approved',
            $n->programme->title.($approve ? ', '.$n->programme->dates().($n->programme->venue ? ', '.$n->programme->venue : '').'.' : ': '.trim((string) $note)),
            'hr.training.nominations.show', [$n->id], $n->programme->number);
    }

    public function withdraw(TrainingNomination $n, ?string $note, User $by): void
    {
        if (! TrainingAccess::canWithdraw($by, $n)) {
            throw new AuthorizationException('This place can no longer be withdrawn.');
        }
        $n->forceFill(['status' => NominationStatus::Withdrawn, 'decision_note' => $note ? trim($note) : null])->save();
        $this->event($n, $by, 'Withdrawn.'.($note ? ' '.trim($note) : ''));
        $this->tell([$n->user, ...TrainingAccess::managers()], $by, 'Training place withdrawn', $n->staff->displayName().': '.$n->programme->title.'.', 'hr.training.nominations.show', [$n->id], $n->programme->number);
    }

    /**
     * HR records who attended once the programme has started. Those who attended report back within the
     * working days set; the programme is marked held once its last day has passed.
     *
     * @param  array<int|string, string>  $marks  nomination id => attended|absent
     */
    public function attendance(TrainingProgramme $programme, array $marks, User $by): int
    {
        $this->mustManage($by);
        if (! $programme->hasStarted() || $programme->status !== TrainingProgrammeStatus::Open) {
            throw ValidationException::withMessages(['marks' => 'Attendance is recorded once the programme has started.']);
        }
        $due = WorkingDays::add($programme->ends_on->max(today()), (int) Setting::get('training_report_days', 10))->toDateString();
        $done = 0;
        DB::transaction(function () use ($programme, $marks, $by, $due, &$done) {
            foreach ($programme->nominations()->where('status', NominationStatus::Approved->value)->get() as $n) {
                $mark = $marks[$n->id] ?? null;
                if (! in_array($mark, ['attended', 'absent'], true)) {
                    continue;
                }
                $n->forceFill(['status' => $mark === 'attended' ? NominationStatus::Attended : NominationStatus::Absent, 'attendance_by' => $by->id,
                    'report_due_on' => $mark === 'attended' ? $due : null])->save();
                $this->event($n, $by, $mark === 'attended' ? 'Attended. Report back due by '.$n->report_due_on->format('j M Y').'.' : 'Did not attend.');
                $done++;
            }
            if ($done && $programme->ends_on->lte(today()) && ! $programme->nominations()->where('status', NominationStatus::Approved->value)->exists()) {
                $programme->forceFill(['status' => TrainingProgrammeStatus::Completed, 'completed_at' => now()])->save();
                $this->event($programme, $by, 'Held. Attendance recorded.');
            }
        });
        if ($done === 0) {
            throw ValidationException::withMessages(['marks' => 'Mark at least one participant as attended or absent.']);
        }
        foreach ($programme->nominations()->where('status', NominationStatus::Attended->value)->where('attendance_by', $by->id)->whereNull('reported_at')->with('user')->get() as $n) {
            $this->tell([$n->user], $by, 'Report back on your training', $programme->title.': send a short report, with the certificate, by '.$n->report_due_on->format('j M Y').'.', 'hr.training.nominations.show', [$n->id], $programme->number);
        }

        return $done;
    }

    /** @param  UploadedFile[]  $files  the certificate and any papers */
    public function report(TrainingNomination $n, string $report, User $by, array $files = []): void
    {
        if (! TrainingAccess::canReport($by, $n)) {
            throw new AuthorizationException('This report is not yours to send.');
        }
        DB::transaction(function () use ($n, $report, $by, $files) {
            $n->forceFill(['report' => trim($report), 'reported_at' => now(), 'status' => NominationStatus::Reported])->save();
            Attachments::storeMany($files, $n, $by, 'report');
            $this->event($n, $by, 'Report back sent'.($files ? ' with '.count($files).' paper'.(count($files) > 1 ? 's' : '') : '').'.');
        });
        $this->tell(TrainingAccess::managers(), $by, 'Training report back', $n->staff->displayName().': '.$n->programme->title.'.', 'hr.training.nominations.show', [$n->id], $n->programme->number);
    }

    /** HR accepts the report (the training goes on the officer's record) or returns it. */
    public function reviewReport(TrainingNomination $n, bool $accept, ?string $note, User $by): void
    {
        if (! TrainingAccess::canAcceptReport($by, $n)) {
            throw new AuthorizationException('This report is not waiting for HR.');
        }
        if (! $accept && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say what is missing.']);
        }
        $p = $n->programme;
        DB::transaction(function () use ($n, $accept, $note, $by, $p) {
            if ($accept) {
                $n->forceFill(['status' => NominationStatus::Completed, 'report_accepted_by' => $by->id, 'report_accepted_at' => now()])->save();
                $n->staff?->history()->create([
                    'kind' => HistoryKind::Training, 'event_date' => $p->ends_on->toDateString(), 'title' => mb_substr($p->title, 0, 200),
                    'details' => collect([$p->kind->label(), $p->provider, $p->venue, $p->dates()])->filter()->implode(' · '), 'reference' => $p->number, 'recorded_by' => $by->id,
                ]);
                $this->event($n, $by, 'Report accepted; the training is on the HR record.'.($note ? ' '.trim($note) : ''));
            } else {
                $n->forceFill(['status' => NominationStatus::Attended])->save();
                $this->event($n, $by, 'Report returned: '.trim((string) $note));
            }
        });
        $this->tell([$n->user], $by, $accept ? 'Training report accepted' : 'Training report returned', $p->title.($accept ? ': on your HR record.' : ': '.trim((string) $note)),
            'hr.training.nominations.show', [$n->id], $p->number);
    }

    // Shared

    private function place(TrainingProgramme $programme, StaffRecord $staff, User $by, ?string $reason, NominationStatus $status, ?User $recommender): TrainingNomination
    {
        $existing = TrainingNomination::where('training_programme_id', $programme->id)->where('staff_record_id', $staff->id)->first();
        if ($existing && ! in_array($existing->status, [NominationStatus::Declined, NominationStatus::Withdrawn], true)) {
            throw ValidationException::withMessages(['reason' => $staff->displayName().' is already '.mb_strtolower($existing->status->label()).' for this programme.']);
        }
        $fields = ['user_id' => $staff->user_id, 'status' => $status, 'reason' => $reason ? trim($reason) : null, 'requested_by' => $by->id,
            'recommender_id' => $recommender?->id, 'recommended_by' => null, 'recommended_at' => null, 'decided_by' => null, 'decided_at' => null, 'decision_note' => null];
        if ($existing) {
            $existing->forceFill($fields)->save();

            return $existing;
        }

        return TrainingNomination::create($fields + ['training_programme_id' => $programme->id, 'staff_record_id' => $staff->id]);
    }

    private function mustBeOpen(TrainingProgramme $programme): void
    {
        if ($programme->status !== TrainingProgrammeStatus::Open || $programme->hasStarted()) {
            throw ValidationException::withMessages(['reason' => 'Nominations for this programme are closed.']);
        }
    }

    private function mustHavePlace(TrainingProgramme $programme): void
    {
        if ($programme->places && $programme->placesTaken() >= $programme->places) {
            throw ValidationException::withMessages(['reason' => 'All '.$programme->places.' places are taken.']);
        }
    }

    private function mustManage(User $by): void
    {
        if (! TrainingAccess::isManager($by)) {
            throw new AuthorizationException('Only HR manages training.');
        }
    }

    private function event(Model $subject, User $by, string $body): void
    {
        $subject->events()->create(['user_id' => $by->id, 'kind' => 'status', 'body' => trim($body)]);
    }

    private function log(Model $subject, User $by, string $event, string $text): void
    {
        activity('training')->causedBy($by)->performedOn($subject)->event($event)->withProperties(['ip' => request()?->ip()])->log($text);
    }

    private function tell(iterable $users, User $by, string $headline, string $detail, string $route, array $params, ?string $reference): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }
}
