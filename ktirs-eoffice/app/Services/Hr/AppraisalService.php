<?php

namespace App\Services\Hr;

use App\Enums\AppraisalCycleStatus;
use App\Enums\AppraisalRating;
use App\Enums\AppraisalStatus;
use App\Enums\Promotability;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\AppraisalAccess;
use App\Support\HrAccess;
use App\Support\WorkingDays;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The year's appraisal (in the manner of the APER form): HR opens it and every officer in service with a login gets
 * a form; the officer writes the self-assessment; the reporting officer scores each factor from 1 to 5, comments and
 * says whether the officer is fit for promotion; the countersigning officer agrees or changes the overall score; the
 * officer signs it as seen, agreeing or not; a disagreement goes to HR, who completes the appraisal.
 */
class AppraisalService
{
    // The year

    /** @param  array<string, mixed>  $data */
    public function saveCycle(?AppraisalCycle $cycle, array $data, User $by): AppraisalCycle
    {
        $this->mustManage($by);
        if ($cycle && $cycle->status === AppraisalCycleStatus::Closed) {
            throw ValidationException::withMessages(['self_due_on' => 'This year is closed.']);
        }
        if ($data['review_due_on'] < $data['self_due_on']) {
            throw ValidationException::withMessages(['review_due_on' => 'Reporting officers need a date after the self-assessment date.']);
        }
        $fields = ['self_due_on' => $data['self_due_on'], 'review_due_on' => $data['review_due_on'], 'notes' => $data['notes'] ?? null];
        if ($cycle) {
            $cycle->update($fields);
            $this->event($cycle, $by, 'Dates changed: self-assessment by '.$cycle->self_due_on->format('j M Y').', reporting officers by '.$cycle->review_due_on->format('j M Y').'.');

            return $cycle;
        }
        if (AppraisalCycle::where('year', $data['year'])->exists()) {
            throw ValidationException::withMessages(['year' => 'There is already an appraisal for '.$data['year'].'.']);
        }
        $cycle = AppraisalCycle::create($fields + ['year' => (int) $data['year'], 'status' => AppraisalCycleStatus::Draft, 'created_by' => $by->id]);
        $this->event($cycle, $by, 'Set up.');

        return $cycle;
    }

    /** Opens the year: every officer in service with a login gets an appraisal form. Returns how many were added. */
    public function open(AppraisalCycle $cycle, User $by): int
    {
        $this->mustManage($by);
        if ($cycle->status !== AppraisalCycleStatus::Draft) {
            throw ValidationException::withMessages(['cycle' => 'This year is already open or closed.']);
        }
        $added = DB::transaction(function () use ($cycle, $by) {
            $cycle->forceFill(['status' => AppraisalCycleStatus::Open, 'opened_by' => $by->id, 'opened_at' => now()])->save();
            $added = $this->populate($cycle);
            $this->event($cycle, $by, 'Opened: '.$added.' officers to be appraised.');
            activity('appraisal')->causedBy($by)->performedOn($cycle)->event('opened')->withProperties(['ip' => request()?->ip()])->log('Opened the '.$cycle->year.' appraisal');

            return $added;
        });
        $officers = User::active()->whereIn('id', $cycle->appraisals()->pluck('user_id')->filter())->get();
        $this->tell($officers, $by, 'Your '.$cycle->year.' appraisal is open', 'Fill in your self-assessment by '.$cycle->self_due_on->format('j M Y').'.', 'hr.appraisals.index', [], null);

        return $added;
    }

    /** Adds officers who joined (or got a login) after the year was opened. Returns how many were added. */
    public function addMissing(AppraisalCycle $cycle, User $by): int
    {
        $this->mustManage($by);
        if (! $cycle->isOpen()) {
            throw ValidationException::withMessages(['cycle' => 'The year is not open.']);
        }
        $before = $cycle->appraisals()->pluck('user_id')->all();
        $added = $this->populate($cycle);
        if ($added > 0) {
            $this->event($cycle, $by, $added.' more officers added.');
            $new = User::active()->whereIn('id', $cycle->appraisals()->whereNotIn('user_id', array_filter($before) ?: [0])->pluck('user_id')->filter())->get();
            $this->tell($new, $by, 'Your '.$cycle->year.' appraisal is open', 'Fill in your self-assessment by '.$cycle->self_due_on->format('j M Y').'.', 'hr.appraisals.index', [], null);
        }

        return $added;
    }

    public function close(AppraisalCycle $cycle, User $by): int
    {
        $this->mustManage($by);
        if (! $cycle->isOpen()) {
            throw ValidationException::withMessages(['cycle' => 'The year is not open.']);
        }

        return DB::transaction(function () use ($cycle, $by) {
            $lapsed = $cycle->appraisals()->whereIn('status', AppraisalStatus::openValues())->update(['status' => AppraisalStatus::Lapsed->value, 'updated_at' => now()]);
            $cycle->forceFill(['status' => AppraisalCycleStatus::Closed, 'closed_by' => $by->id, 'closed_at' => now()])->save();
            $this->event($cycle, $by, 'Closed.'.($lapsed ? ' '.$lapsed.' appraisals were not completed.' : ''));
            activity('appraisal')->causedBy($by)->performedOn($cycle)->event('closed')->withProperties(['ip' => request()?->ip()])->log('Closed the '.$cycle->year.' appraisal');

            return $lapsed;
        });
    }

    // The form

    /** @param  array<string, mixed>  $data */
    public function saveSelf(Appraisal $a, array $data, bool $submit, User $by): void
    {
        if (! AppraisalAccess::canFill($by, $a)) {
            throw new AuthorizationException('This self-assessment is not open to you.');
        }
        $a->fill(collect($data)->only(['duties', 'achievements', 'difficulties', 'training_needs'])->map(fn ($v) => $v !== null ? trim((string) $v) : null)->all());
        if (! $submit) {
            $a->save();

            return;
        }
        if (! $a->duties || ! $a->achievements) {
            throw ValidationException::withMessages(['achievements' => 'Write your main duties and what you achieved before sending.']);
        }
        if (! $a->reporting_officer_id) {
            $a->save();
            throw ValidationException::withMessages(['achievements' => 'No reporting officer is named on your appraisal. Your draft is saved; HR has been asked to name one.']);
        }
        DB::transaction(function () use ($a, $by) {
            $a->forceFill(['status' => AppraisalStatus::Reporting, 'submitted_at' => now()])->save();
            $this->event($a, $by, 'Self-assessment sent to the reporting officer.');
        });
        $this->tell([$a->reportingOfficer], $by, 'Appraisal to report on: '.$a->staff?->displayName(),
            'The self-assessment is in. Score and comment by '.$a->cycle->review_due_on->format('j M Y').'.', 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
    }

    /** @param  array<string, mixed>  $data */
    public function report(Appraisal $a, array $data, User $by): void
    {
        if (! AppraisalAccess::canReport($by, $a)) {
            throw new AuthorizationException('This appraisal is not waiting for your report.');
        }
        $scores = [];
        foreach (array_keys(Appraisal::factors()) as $key) {
            $score = (int) ($data['scores'][$key] ?? 0);
            if ($score < 1 || $score > 5) {
                throw ValidationException::withMessages(['scores.'.$key => 'Score every factor from 1 to 5.']);
            }
            $scores[$key] = $score;
        }
        DB::transaction(function () use ($a, $data, $scores, $by) {
            $a->forceFill([
                'scores' => $scores, 'strengths' => $this->clean($data['strengths'] ?? null), 'improvements' => $this->clean($data['improvements'] ?? null),
                'reporting_comments' => trim((string) $data['reporting_comments']), 'promotability' => Promotability::from($data['promotability']),
                'reviewed_by' => $by->id, 'reviewed_at' => now(),
            ]);
            $average = $a->averageScore();
            $this->event($a, $by, 'Reporting officer scored the officer: average '.number_format($average, 2).' ('.AppraisalRating::fromScore($average)->label().').', true);
            if ($a->countersigning_officer_id) {
                $a->status = AppraisalStatus::Countersigning;
                $a->save();
                $this->event($a, $by, 'Sent to the countersigning officer.');
            } else {
                $this->toOfficer($a, $by);
            }
        });
        if ($a->status === AppraisalStatus::Countersigning) {
            $this->tell([$a->countersigningOfficer], $by, 'Appraisal to countersign: '.$a->staff?->displayName(), 'The reporting officer has scored the officer.', 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
        } else {
            $this->tellOfficer($a, $by);
        }
    }

    public function returnToOfficer(Appraisal $a, string $note, User $by): void
    {
        if (! AppraisalAccess::canReport($by, $a)) {
            throw new AuthorizationException('This appraisal is not waiting for your report.');
        }
        if (! $a->cycle->isOpen()) {
            throw ValidationException::withMessages(['note' => 'The year is closed.']);
        }
        $a->forceFill(['status' => AppraisalStatus::SelfAssessment])->save();
        $this->event($a, $by, 'Returned to the officer: '.trim($note));
        $this->tell([$a->user], $by, 'Your self-assessment was returned', trim($note), 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
    }

    public function countersign(Appraisal $a, bool $agrees, ?float $score, ?string $comments, User $by): void
    {
        if (! AppraisalAccess::canCountersign($by, $a)) {
            throw new AuthorizationException('This appraisal is not waiting for your countersignature.');
        }
        if (! $agrees && ($score === null || $score < 1 || $score > 5)) {
            throw ValidationException::withMessages(['countersign_score' => 'Give the overall score you think right, from 1 to 5.']);
        }
        if (! $agrees && ! trim((string) $comments)) {
            throw ValidationException::withMessages(['countersign_comments' => 'Say why you differ from the reporting officer.']);
        }
        DB::transaction(function () use ($a, $agrees, $score, $comments, $by) {
            $a->forceFill([
                'countersign_agrees' => $agrees, 'countersign_score' => $agrees ? null : round($score, 2), 'countersign_comments' => $this->clean($comments),
                'countersigned_by' => $by->id, 'countersigned_at' => now(),
            ]);
            $this->event($a, $by, $agrees ? 'Countersigning officer agreed with the reporting officer.' : 'Countersigning officer changed the overall score to '.number_format($score, 2).'.', true);
            $this->toOfficer($a, $by);
        });
        $this->tellOfficer($a, $by);
    }

    public function acknowledge(Appraisal $a, bool $agrees, ?string $comments, User $by): void
    {
        if (! AppraisalAccess::canAcknowledge($by, $a)) {
            throw new AuthorizationException('This appraisal is not waiting for your signature.');
        }
        if (! $agrees && ! trim((string) $comments)) {
            throw ValidationException::withMessages(['officer_comments' => 'Say what you disagree with.']);
        }
        DB::transaction(function () use ($a, $agrees, $comments, $by) {
            $a->forceFill(['officer_agrees' => $agrees, 'officer_comments' => $this->clean($comments), 'acknowledged_at' => now()]);
            if ($agrees) {
                $this->event($a, $by, 'Officer signed it as seen and agreed.'.($comments ? ' '.trim($comments) : ''));
                $this->complete($a, $by, null);
            } else {
                $a->status = AppraisalStatus::Disputed;
                $a->save();
                $this->event($a, $by, 'Officer signed it as seen but disagrees: '.trim((string) $comments));
            }
        });
        if (! $agrees) {
            $this->tell(AppraisalAccess::managers(), $by, 'Appraisal disagreement: '.$a->staff?->displayName(), 'The officer disagrees with their '.$a->cycle->year.' appraisal.', 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
        }
    }

    /** HR completes an appraisal the officer disagrees with, after looking into it; the score may be changed, with the reason. */
    public function settle(Appraisal $a, string $note, ?float $score, User $by): void
    {
        if (! AppraisalAccess::canSettle($by, $a)) {
            throw new AuthorizationException('Only HR settles a disagreement.');
        }
        if ($score !== null && ($score < 1 || $score > 5)) {
            throw ValidationException::withMessages(['score' => 'A score is from 1 to 5.']);
        }
        DB::transaction(function () use ($a, $note, $score, $by) {
            $a->hr_note = trim($note);
            if ($score !== null && round($score, 2) !== $a->finalScore()) {
                $a->countersign_score = round($score, 2);
                $this->event($a, $by, 'HR changed the overall score to '.number_format($score, 2).'.', true);
            }
            $this->event($a, $by, 'Disagreement settled by HR: '.trim($note));
            $this->complete($a, $by, $by);
        });
        $this->tell([$a->user], $by, 'Your appraisal is completed', 'HR has looked into your disagreement: '.trim($note), 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
    }

    /** Completes an appraisal the officer has not signed in time, as seen. Used by the reminders. */
    public function takeAsSeen(Appraisal $a): void
    {
        if ($a->status !== AppraisalStatus::Acknowledging) {
            return;
        }
        DB::transaction(function () use ($a) {
            $a->events()->create(['user_id' => null, 'kind' => 'status', 'internal' => false,
                'body' => 'Completed as seen: the officer did not sign within '.(int) Setting::get('appraisal_acknowledge_days', 5).' working days.']);
            $this->complete($a, null, null);
        });
    }

    public function reassign(Appraisal $a, ?int $reportingId, ?int $countersigningId, User $by): void
    {
        if (! AppraisalAccess::canReassign($by, $a)) {
            throw new AuthorizationException('The officers on this appraisal can no longer be changed.');
        }
        if (! $reportingId) {
            throw ValidationException::withMessages(['reporting_officer_id' => 'Name the reporting officer.']);
        }
        if (in_array($a->user_id, [$reportingId, $countersigningId], true) || $reportingId === $countersigningId) {
            throw ValidationException::withMessages(['reporting_officer_id' => 'The officer cannot appraise themselves, and the two officers must be different people.']);
        }
        $reporting = User::active()->findOrFail($reportingId);
        $countersigning = $countersigningId ? User::active()->findOrFail($countersigningId) : null;
        if (! AppraisalAccess::canAppraise($reporting) || ($countersigning && ! AppraisalAccess::canAppraise($countersigning))) {
            throw ValidationException::withMessages(['reporting_officer_id' => 'Reporting and countersigning officers must be a Head of Unit or above.']);
        }
        $was = [$a->reporting_officer_id, $a->countersigning_officer_id];
        DB::transaction(function () use ($a, $reporting, $countersigning, $by) {
            $a->forceFill(['reporting_officer_id' => $reporting->id, 'countersigning_officer_id' => $countersigning?->id]);
            if ($a->status === AppraisalStatus::Countersigning && ! $countersigning) {
                $this->toOfficer($a, $by);
            } else {
                $a->save();
            }
            $this->event($a, $by, 'Reporting officer: '.$reporting->name.'; countersigning officer: '.($countersigning?->name ?? 'none').'.');
        });
        if ($a->status === AppraisalStatus::Reporting && $was[0] !== $reporting->id) {
            $this->tell([$reporting], $by, 'Appraisal to report on: '.$a->staff?->displayName(), 'You are now the reporting officer.', 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
        } elseif ($a->status === AppraisalStatus::Countersigning && $countersigning && $was[1] !== $countersigning->id) {
            $this->tell([$countersigning], $by, 'Appraisal to countersign: '.$a->staff?->displayName(), 'You are now the countersigning officer.', 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
        } elseif ($a->status === AppraisalStatus::Acknowledging) {
            $this->tellOfficer($a, $by);
        }
    }

    public function cancel(Appraisal $a, string $note, User $by): void
    {
        if (! AppraisalAccess::canCancel($by, $a)) {
            throw new AuthorizationException('This appraisal cannot be cancelled.');
        }
        $a->forceFill(['status' => AppraisalStatus::Cancelled])->save();
        $this->event($a, $by, 'Cancelled: '.trim($note));
    }

    /**
     * Who reports on and countersigns an officer's appraisal. Below Director: their immediate head reports and the
     * head above countersigns (the Director, else the ED). A Director: the ED over the department reports and the EC
     * countersigns (the EC alone where no ED is over it). An ED: the EC, with no countersigning. The EC is not appraised.
     *
     * @return array{0: ?User, 1: ?User}
     */
    public function officersFor(StaffRecord $staff): array
    {
        $rank = $staff->rank;
        $ec = HrAccess::chairman();
        $ed = $staff->directorate?->supervising_ed_id ? User::active()->find($staff->directorate->supervising_ed_id) : null;
        if ($rank === Rank::ExecutiveChairman) {
            return [null, null];
        }
        if ($rank === Rank::ExecutiveDirector) {
            return [$this->notSelf($ec, $staff), null];
        }
        if ($rank === Rank::Director) {
            $reporting = $this->notSelf($ed, $staff) ?? $this->notSelf($ec, $staff);

            return [$reporting, $reporting && $ec && $reporting->id !== $ec->id ? $ec : null];
        }
        $reporting = HrAccess::immediateHead($staff);
        $director = $staff->directorate?->head_user_id ? User::active()->find($staff->directorate->head_user_id) : null;
        $countersigning = collect([$director, $ed, $ec])->first(fn ($u) => $u && $u->id !== $staff->user_id && $u->id !== $reporting?->id);
        if (! $reporting) {
            return [$countersigning, null];
        }
        // The head above the reporting officer: skip the Director when the Director is the one reporting
        if ($reporting->id === $director?->id) {
            $countersigning = collect([$ed, $ec])->first(fn ($u) => $u && $u->id !== $staff->user_id && $u->id !== $reporting->id);
        }

        return [$reporting, $countersigning];
    }

    // Shared

    private function populate(AppraisalCycle $cycle): int
    {
        $have = $cycle->appraisals()->pluck('staff_record_id')->all();
        $added = 0;
        StaffRecord::with('directorate', 'department')->where('status', StaffStatus::Active->value)->whereNotNull('user_id')
            ->where('rank', '!=', Rank::ExecutiveChairman->value)->whereNotIn('id', $have ?: [0])
            ->orderBy('id')->chunk(200, function ($records) use ($cycle, &$added) {
                foreach ($records as $staff) {
                    [$reporting, $countersigning] = $this->officersFor($staff);
                    $cycle->appraisals()->create([
                        'staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'directorate_id' => $staff->directorate_id, 'department_id' => $staff->department_id,
                        'grade_level' => $staff->grade_level, 'designation' => $staff->designation, 'status' => AppraisalStatus::SelfAssessment,
                        'reporting_officer_id' => $reporting?->id, 'countersigning_officer_id' => $countersigning?->id,
                    ]);
                    $added++;
                }
            });

        return $added;
    }

    /** Shows the finished assessment to the officer to sign as seen. Does not notify. */
    private function toOfficer(Appraisal $a, User $by): void
    {
        $score = $a->finalScore();
        $a->forceFill([
            'status' => AppraisalStatus::Acknowledging, 'score' => $score, 'rating' => $score !== null ? AppraisalRating::fromScore($score) : null,
            'acknowledge_due_on' => WorkingDays::add(today(), (int) Setting::get('appraisal_acknowledge_days', 5))->toDateString(),
        ])->save();
        $this->event($a, $by, 'Shown to the officer to sign as seen.');
    }

    private function complete(Appraisal $a, ?User $by, ?User $hr): void
    {
        $score = $a->finalScore();
        $a->forceFill([
            'status' => AppraisalStatus::Completed, 'score' => $score, 'rating' => $score !== null ? AppraisalRating::fromScore($score) : null,
            'completed_by' => $hr?->id, 'completed_at' => now(),
        ])->save();
        activity('appraisal')->causedBy($by)->performedOn($a)->event('completed')->withProperties(['ip' => request()?->ip()])
            ->log('Appraisal '.$a->cycle->year.' completed: '.$a->staff?->displayName());
    }

    private function tellOfficer(Appraisal $a, User $by): void
    {
        $this->tell([$a->user], $by, 'Your '.$a->cycle->year.' appraisal is ready to see',
            'Read it and sign it as seen by '.$a->acknowledge_due_on?->format('j M Y').'. You may say if you disagree.', 'hr.appraisals.show', [$a->id], $a->cycle->year.' appraisal');
    }

    private function notSelf(?User $user, StaffRecord $staff): ?User
    {
        return $user && $user->id !== $staff->user_id ? $user : null;
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    private function mustManage(User $by): void
    {
        if (! AppraisalAccess::isManager($by)) {
            throw new AuthorizationException('Only HR manages the appraisal.');
        }
    }

    private function event(Model $subject, User $by, string $body, bool $internal = false): void
    {
        $subject->events()->create(['user_id' => $by->id, 'kind' => 'status', 'internal' => $internal, 'body' => trim($body)]);
    }

    private function tell(iterable $users, User $by, string $headline, string $detail, string $route, array $params, ?string $reference): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }
}
