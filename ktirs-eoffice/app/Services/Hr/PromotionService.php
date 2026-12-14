<?php

namespace App\Services\Hr;

use App\Enums\AppraisalStatus;
use App\Enums\DisciplinePenalty;
use App\Enums\DisciplineStatus;
use App\Enums\HistoryKind;
use App\Enums\PromotionCandidateStatus;
use App\Enums\PromotionExerciseStatus;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Models\Appraisal;
use App\Models\DisciplinaryCase;
use App\Models\PromotionCandidate;
use App\Models\PromotionExercise;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\AppraisalAccess;
use App\Support\HrAccess;
use App\Support\ReferenceNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The year's promotion exercise. HR lists the officers who have served long enough on their grade (with their recent
 * appraisal scores and any open disciplinary case), records examination scores where the new grade needs one, and
 * recommends or not; the EC approves; HR then puts the promotions on the records (grade, step 1, designation, rank,
 * date of present appointment, a career history entry) and the officers get their letters.
 */
class PromotionService
{
    public function create(int $year, string $effectiveOn, ?string $notes, User $by): PromotionExercise
    {
        $this->mustManage($by);
        if (PromotionExercise::where('year', $year)->exists()) {
            throw ValidationException::withMessages(['year' => 'There is already a promotion exercise for '.$year.'.']);
        }
        $exercise = PromotionExercise::create(['year' => $year, 'effective_on' => $effectiveOn, 'status' => PromotionExerciseStatus::Draft, 'notes' => $notes ? trim($notes) : null, 'created_by' => $by->id]);
        $this->event($exercise, $by, 'Set up, to take effect on '.$exercise->effective_on->format('j M Y').'.');

        return $exercise;
    }

    public function update(PromotionExercise $exercise, string $effectiveOn, ?string $notes, User $by): void
    {
        $this->mustBeDraft($exercise, $by);
        $exercise->update(['effective_on' => $effectiveOn, 'notes' => $notes ? trim($notes) : null]);
        $this->event($exercise, $by, 'To take effect on '.$exercise->effective_on->format('j M Y').'.');
        $this->refresh($exercise, $by, false);
    }

    /** Lists every officer in service who has served long enough on their grade by the effective date. Returns how many were added. */
    public function findDue(PromotionExercise $exercise, User $by): int
    {
        $this->mustBeDraft($exercise, $by);
        $have = $exercise->candidates()->pluck('staff_record_id')->all();
        $added = 0;
        DB::transaction(function () use ($exercise, $have, &$added) {
            StaffRecord::where('status', StaffStatus::Active->value)->whereNotNull('grade_level')->where('grade_level', '<', 17)
                ->whereNotIn('rank', [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value])->whereNotIn('id', $have ?: [0])
                ->orderBy('id')->chunk(200, function ($records) use ($exercise, &$added) {
                    foreach ($records as $staff) {
                        $since = $this->onGradeSince($staff);
                        if (! $since || $this->years($since, $exercise->effective_on) < $this->yearsNeeded((int) $staff->grade_level)) {
                            continue;
                        }
                        $this->place($exercise, $staff, false);
                        $added++;
                    }
                });
        });
        $this->event($exercise, $by, $added ? $added.' officers due by years on grade added to the list.' : 'No more officers are due by years on grade.');

        return $added;
    }

    public function add(PromotionExercise $exercise, StaffRecord $staff, User $by): PromotionCandidate
    {
        $this->mustBeDraft($exercise, $by);
        if (! $staff->status?->allowsLogin()) {
            throw ValidationException::withMessages(['staff_record_id' => $staff->displayName().' is not in service.']);
        }
        if ($exercise->candidates()->where('staff_record_id', $staff->id)->exists()) {
            throw ValidationException::withMessages(['staff_record_id' => $staff->displayName().' is already on the list.']);
        }
        if (! $staff->grade_level || $staff->grade_level >= 17) {
            throw ValidationException::withMessages(['staff_record_id' => $staff->displayName().' has no grade level below 17 on record.']);
        }
        $candidate = $this->place($exercise, $staff, true);
        $this->event($exercise, $by, $staff->displayName().' added to the list by HR.');

        return $candidate;
    }

    public function remove(PromotionCandidate $c, User $by): void
    {
        $this->mustBeDraft($c->exercise, $by);
        $this->event($c->exercise, $by, $c->staff?->displayName().' taken off the list.');
        $c->delete();
    }

    /** Looks again at every listed officer: years on grade, appraisals, open cases. */
    public function refresh(PromotionExercise $exercise, User $by, bool $record = true): void
    {
        $this->mustBeDraft($exercise, $by);
        foreach ($exercise->candidates()->with('staff')->get() as $c) {
            if ($c->staff) {
                $c->forceFill($this->standing($exercise, $c->staff))->save();
            }
        }
        if ($record) {
            $this->event($exercise, $by, 'Eligibility checked again.');
        }
    }

    /**
     * HR's recommendation on one officer, with the examination score and where the officer would go.
     *
     * @param  array<string, mixed>  $data
     */
    public function recommend(PromotionCandidate $c, array $data, User $by): void
    {
        $this->mustBeDraft($c->exercise, $by);
        $c->fill([
            'exam_score' => $data['exam_score'] ?? null, 'to_grade' => (int) $data['to_grade'], 'to_designation' => $this->clean($data['to_designation'] ?? null),
            'to_rank' => $data['to_rank'] ?? null, 'hr_note' => $this->clean($data['hr_note'] ?? null),
        ]);
        if ($c->to_grade <= (int) $c->from_grade || $c->to_grade > 17) {
            throw ValidationException::withMessages(['to_grade' => 'The new grade must be above GL '.$c->from_grade.' and at most 17.']);
        }
        $action = $data['action'];
        if ($action === 'recommend') {
            if ($c->needsExam() && ! $c->passedExam()) {
                throw ValidationException::withMessages(['exam_score' => 'Promotion to GL '.$c->to_grade.' needs a pass in the examination ('.Setting::get('promotion_pass_mark', 60).' or more).']);
            }
            if (! $c->eligible && ! $c->hr_note) {
                throw ValidationException::withMessages(['hr_note' => 'The officer does not meet every condition. Give the reason for recommending them.']);
            }
            $c->status = PromotionCandidateStatus::Recommended;
        } elseif ($action === 'not_recommend') {
            if (! $c->hr_note) {
                throw ValidationException::withMessages(['hr_note' => 'Say why the officer is not recommended.']);
            }
            $c->status = PromotionCandidateStatus::NotRecommended;
        } else {
            $c->status = PromotionCandidateStatus::Listed;
        }
        $c->save();
        $this->event($c, $by, $c->status->label().($c->hr_note ? ': '.$c->hr_note : '').'.');
    }

    public function submit(PromotionExercise $exercise, User $by): void
    {
        $this->mustBeDraft($exercise, $by);
        $listed = $exercise->candidates()->where('status', PromotionCandidateStatus::Listed->value)->count();
        if ($listed > 0) {
            throw ValidationException::withMessages(['exercise' => $listed.' officers on the list have no recommendation yet.']);
        }
        $recommended = $exercise->candidates()->where('status', PromotionCandidateStatus::Recommended->value)->count();
        if ($recommended === 0) {
            throw ValidationException::withMessages(['exercise' => 'Recommend at least one officer before sending the list.']);
        }
        $exercise->forceFill(['status' => PromotionExerciseStatus::Submitted, 'submitted_by' => $by->id, 'submitted_at' => now(), 'return_note' => null])->save();
        $this->event($exercise, $by, 'Sent to the Executive Chairman: '.$recommended.' officers recommended.');
        $this->log($exercise, $by, 'submitted', 'Sent the '.$exercise->year.' promotion list for approval');
        $this->tell([HrAccess::chairman()], $by, 'Promotion '.$exercise->year.' for your approval', $recommended.' officers recommended for promotion.', 'hr.promotions.show', [$exercise->id], null);
    }

    /**
     * The EC's decision on each recommended officer: approved unless struck out.
     *
     * @param  int[]  $notApproved  candidate ids not approved
     * @param  array<int, string>  $notes  candidate id => note
     */
    public function approve(PromotionExercise $exercise, array $notApproved, array $notes, ?string $note, User $by): int
    {
        if (! $by->isEc() || $exercise->status !== PromotionExerciseStatus::Submitted) {
            throw new AuthorizationException('This promotion list is not waiting for your approval.');
        }
        $approved = 0;
        DB::transaction(function () use ($exercise, $notApproved, $notes, $note, $by, &$approved) {
            foreach ($exercise->candidates()->where('status', PromotionCandidateStatus::Recommended->value)->get() as $c) {
                $no = in_array($c->id, $notApproved, true);
                $c->forceFill(['status' => $no ? PromotionCandidateStatus::NotApproved : PromotionCandidateStatus::Approved, 'decision_note' => $this->clean($notes[$c->id] ?? null)])->save();
                $approved += $no ? 0 : 1;
                $this->event($c, $by, ($no ? 'Not approved by the EC' : 'Approved by the EC').($c->decision_note ? ': '.$c->decision_note : '').'.');
            }
            $exercise->forceFill(['status' => PromotionExerciseStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now()])->save();
            $this->event($exercise, $by, 'Approved: '.$approved.' promotions.'.($note ? ' '.trim($note) : ''));
            $this->log($exercise, $by, 'approved', 'Approved the '.$exercise->year.' promotions');
        });
        $this->tell(AppraisalAccess::managers(), $by, 'Promotion '.$exercise->year.' approved', $approved.' promotions approved. Put them on the records and issue the letters.', 'hr.promotions.show', [$exercise->id], null);

        return $approved;
    }

    public function returnExercise(PromotionExercise $exercise, string $note, User $by): void
    {
        if (! $by->isEc() || $exercise->status !== PromotionExerciseStatus::Submitted) {
            throw new AuthorizationException('This promotion list is not waiting for your approval.');
        }
        $exercise->forceFill(['status' => PromotionExerciseStatus::Draft, 'return_note' => trim($note)])->save();
        $this->event($exercise, $by, 'Returned: '.trim($note));
        $this->tell([$exercise->submitter], $by, 'Promotion '.$exercise->year.' returned', trim($note), 'hr.promotions.show', [$exercise->id], null);
    }

    /** Puts the approved promotions on the records and numbers the letters. Returns how many officers were promoted. */
    public function implement(PromotionExercise $exercise, User $by): int
    {
        $this->mustManage($by);
        if ($exercise->status !== PromotionExerciseStatus::Approved) {
            throw ValidationException::withMessages(['exercise' => 'Only an approved promotion list can be put on the records.']);
        }
        $promoted = collect();
        DB::transaction(function () use ($exercise, $by, $promoted) {
            foreach ($exercise->candidates()->where('status', PromotionCandidateStatus::Approved->value)->with('staff')->get() as $c) {
                $staff = $c->staff;
                if (! $staff || $staff->trashed() || $staff->hasLeft()) {
                    $c->forceFill(['status' => PromotionCandidateStatus::NotApproved, 'decision_note' => trim(($c->decision_note ? $c->decision_note.' ' : '').'Left the service before the promotion was put on the record.')])->save();

                    continue;
                }
                $before = ['grade_level' => $staff->grade_level, 'step' => $staff->step, 'designation' => $staff->designation, 'rank' => $staff->rank->value];
                $staff->grade_level = $c->to_grade;
                $staff->step = 1;
                if ($c->to_designation) {
                    $staff->designation = $c->to_designation;
                }
                if ($c->to_rank) {
                    $staff->rank = $c->to_rank;
                }
                $staff->date_of_present_appointment = $exercise->effective_on->toDateString();
                $staff->updated_by = $by->id;
                $staff->save();
                $letter = ReferenceNumber::promotionLetter();
                $history = $staff->history()->create([
                    'kind' => HistoryKind::Promotion, 'event_date' => $exercise->effective_on->toDateString(),
                    'title' => 'Promoted from GL '.($before['grade_level'] ?? '—').' to GL '.$staff->grade_level.($staff->designation ? ' ('.$staff->designation.')' : ''),
                    'details' => $exercise->year.' promotion exercise, approved by the Executive Chairman.', 'reference' => $letter,
                    'data' => ['before' => $before, 'after' => ['grade_level' => $staff->grade_level, 'step' => $staff->step, 'designation' => $staff->designation, 'rank' => $staff->rank->value]],
                    'recorded_by' => $by->id,
                ]);
                $c->forceFill(['status' => PromotionCandidateStatus::Promoted, 'letter_number' => $letter, 'staff_history_id' => $history->id, 'promoted_at' => now()])->save();
                $this->event($c, $by, 'Promotion put on the record; letter '.$letter.'.');
                $promoted->push($c);
            }
            $exercise->forceFill(['status' => PromotionExerciseStatus::Implemented, 'implemented_by' => $by->id, 'implemented_at' => now()])->save();
            $this->event($exercise, $by, $promoted->count().' promotions put on the records; letters issued.');
            $this->log($exercise, $by, 'implemented', 'Put the '.$exercise->year.' promotions on the records');
        });
        foreach ($promoted as $c) {
            $this->tell([$c->user], $by, 'Congratulations: you have been promoted', 'To '.PromotionCandidate::gradeLabel($c->to_grade).' with effect from '.$exercise->effective_on->format('j M Y').'. Your letter is ready.',
                'hr.promotions.letter', [$c->id], $c->letter_number);
        }

        return $promoted->count();
    }

    // Standing

    public function onGradeSince(StaffRecord $staff): ?Carbon
    {
        return $staff->date_of_present_appointment ?? $staff->date_of_first_appointment;
    }

    public function yearsNeeded(int $grade): int
    {
        return match (true) {
            $grade <= 6 => (int) Setting::get('promotion_years_junior', 2),
            $grade <= 13 => (int) Setting::get('promotion_years_senior', 3),
            default => (int) Setting::get('promotion_years_management', 4),
        };
    }

    /** The next grade level, passing over the grades not in use. */
    public function nextGrade(int $grade): int
    {
        $skip = array_filter(array_map('intval', preg_split('/[\s,]+/', (string) Setting::get('promotion_skip_grades', '11'))));
        $next = $grade + 1;
        while (in_array($next, $skip, true) && $next < 17) {
            $next++;
        }

        return min($next, 17);
    }

    /**
     * Where an officer stands for this exercise.
     *
     * @return array<string, mixed>
     */
    public function standing(PromotionExercise $exercise, StaffRecord $staff): array
    {
        $since = $this->onGradeSince($staff);
        $years = $since ? $this->years($since, $exercise->effective_on) : null;
        $needed = $this->yearsNeeded((int) $staff->grade_level);
        $count = (int) Setting::get('promotion_appraisal_years', 2);
        $min = (float) Setting::get('promotion_min_score', 2.5);
        $appraisals = Appraisal::where('staff_record_id', $staff->id)->where('status', AppraisalStatus::Completed->value)->whereNotNull('score')
            ->whereHas('cycle', fn ($q) => $q->whereBetween('year', [$exercise->year - $count, $exercise->year - 1]))->pluck('score');
        $score = $appraisals->isNotEmpty() ? round($appraisals->avg(fn ($s) => (float) $s), 2) : null;
        $open = DisciplinaryCase::where('staff_record_id', $staff->id)->whereNotIn('status', [DisciplineStatus::Closed->value, DisciplineStatus::Withdrawn->value])->count();
        $penalised = DisciplinaryCase::where('staff_record_id', $staff->id)->where('status', DisciplineStatus::Closed->value)
            ->where('decided_at', '>=', $exercise->effective_on->copy()->subYear())->get()
            ->first(fn ($case) => in_array($case->appeal_penalty ?? $case->penalty, [DisciplinePenalty::Deferment, DisciplinePenalty::Suspension, DisciplinePenalty::Reduction], true));

        $short = [];
        if ($years === null) {
            $short[] = 'No date of present appointment on record';
        } elseif ($years < $needed) {
            $short[] = number_format($years, 1).' years on grade; '.$needed.' needed';
        }
        if ($score === null) {
            $short[] = 'No completed appraisal for '.($exercise->year - $count).'–'.($exercise->year - 1);
        } elseif ($score < $min) {
            $short[] = 'Average appraisal score '.number_format($score, 2).', below '.number_format($min, 1);
        }
        if ($open > 0) {
            $short[] = $open === 1 ? 'A disciplinary case is open' : $open.' disciplinary cases are open';
        }
        if ($penalised) {
            $short[] = 'Penalty in the last year: '.mb_strtolower(($penalised->appeal_penalty ?? $penalised->penalty)->label());
        }

        return [
            'from_grade' => $staff->grade_level, 'from_step' => $staff->step, 'from_designation' => $staff->designation, 'from_rank' => $staff->rank,
            'directorate_id' => $staff->directorate_id, 'department_id' => $staff->department_id, 'user_id' => $staff->user_id,
            'on_grade_since' => $since?->toDateString(), 'years_on_grade' => $years, 'appraisal_score' => $score, 'appraisals_counted' => $appraisals->count(),
            'open_cases' => $open, 'eligible' => $short === [], 'shortfalls' => $short,
        ];
    }

    private function place(PromotionExercise $exercise, StaffRecord $staff, bool $byHr): PromotionCandidate
    {
        return $exercise->candidates()->create($this->standing($exercise, $staff) + [
            'staff_record_id' => $staff->id, 'status' => PromotionCandidateStatus::Listed, 'added_by_hr' => $byHr,
            'to_grade' => $this->nextGrade((int) $staff->grade_level),
        ]);
    }

    private function years(Carbon $since, Carbon $on): float
    {
        return round($since->diffInDays($on, false) / 365.25, 1);
    }

    private function mustBeDraft(PromotionExercise $exercise, User $by): void
    {
        $this->mustManage($by);
        if ($exercise->status !== PromotionExerciseStatus::Draft) {
            throw ValidationException::withMessages(['exercise' => 'The list is with the EC or already approved, and can no longer be changed.']);
        }
    }

    private function mustManage(User $by): void
    {
        if (! AppraisalAccess::isManager($by)) {
            throw new AuthorizationException('Only HR runs the promotion exercise.');
        }
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    private function event(Model $subject, User $by, string $body): void
    {
        $subject->events()->create(['user_id' => $by->id, 'kind' => 'status', 'internal' => true, 'body' => trim($body)]);
    }

    private function log(Model $subject, User $by, string $event, string $text): void
    {
        activity('promotion')->causedBy($by)->performedOn($subject)->event($event)->withProperties(['ip' => request()?->ip()])->log($text);
    }

    private function tell(iterable $users, User $by, string $headline, string $detail, string $route, array $params, ?string $reference): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }
}
