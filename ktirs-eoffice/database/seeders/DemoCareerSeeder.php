<?php

namespace Database\Seeders;

use App\Enums\AppraisalRating;
use App\Enums\AppraisalStatus;
use App\Enums\IdCardReason;
use App\Enums\IdCardStatus;
use App\Enums\PromotionCandidateStatus;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\IdCard;
use App\Models\PromotionExercise;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Hr\AppraisalService;
use App\Services\Hr\IdCardService;
use App\Services\Hr\PromotionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Sample appraisal, promotion and ID card records for the DEMO users. Appraisal: last year's closed (every form
 * completed but two that lapsed); this year's open, with forms at every stage (self-assessments, some late; with
 * reporting and countersigning officers; waiting for the officer's signature; a disagreement for HR; completed).
 * Promotion: this year's exercise put on the records, next year's with the EC for approval. ID cards: in use, one
 * expiring, one reported lost with its replacement asked for, one replaced, asked for, to print, to hand over,
 * declined and returned. Plain placeholder photos are added for the officers with cards. Everything is fictitious.
 */
class DemoCareerSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    private User $hr;

    private User $ec;

    public function run(AppraisalService $appraisals, PromotionService $promotions, IdCardService $cards): void
    {
        if (AppraisalCycle::exists() || PromotionExercise::exists() || IdCard::exists()) {
            return;
        }
        $hr = User::where('staff_id', 'DEMO-0030')->first();
        $ec = User::where('staff_id', 'DEMO-0001')->first();
        if (! $hr || ! $ec || ! StaffRecord::where('file_number', 'DEMO-0011')->exists()) {
            return;
        }
        [$this->hr, $this->ec] = [$hr, $ec];
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $this->lastYear($appraisals);
        $this->promotionsThisYear($promotions);
        $this->thisYear($appraisals);
        $this->promotionsNextYear($promotions);
        $this->idCards($cards);
    }

    /** Last year's appraisal: completed (scores spread across the ratings) and closed. */
    private function lastYear(AppraisalService $s): void
    {
        $year = $this->now->year - 1;
        $cycle = $this->at(420, fn () => $s->saveCycle(null, ['year' => $year, 'self_due_on' => $year.'-11-14', 'review_due_on' => $year.'-12-12'], $this->hr));
        $this->at(410, fn () => $s->open($cycle, $this->hr));
        $factors = array_keys(config('eoffice.appraisal_factors'));
        foreach ($cycle->appraisals()->orderBy('id')->get() as $i => $a) {
            if (in_array($i, [7, 23], true) || ! $a->reporting_officer_id) {
                continue; // never sent: lapse when the year closes
            }
            $base = [4, 3, 4, 5, 3, 4, 2, 4, 3, 4][$i % 10];
            $scores = [];
            foreach ($factors as $k => $f) {
                $scores[$f] = max(1, min(5, $base + (($i + $k) % 3 === 0 ? 1 : (($i + $k) % 4 === 0 ? -1 : 0))));
            }
            $avg = round(array_sum($scores) / count($scores), 2);
            $a->forceFill([
                'duties' => 'The duties of the post as set out in the schedule of duties.', 'achievements' => 'Targets for the year met; see the unit\'s returns.',
                'submitted_at' => $this->now->subDays(395), 'scores' => $scores, 'reporting_comments' => $avg >= 3.5 ? 'A dependable officer who works well with others.' : 'Capable, but needs to improve attendance and timeliness.',
                'promotability' => $avg >= 3.5 ? 'ready' : ($avg >= 2.5 ? 'not_yet' : 'not_ready'), 'reviewed_by' => $a->reporting_officer_id, 'reviewed_at' => $this->now->subDays(385),
                'countersign_agrees' => $a->countersigning_officer_id ? true : null, 'countersigned_by' => $a->countersigning_officer_id, 'countersigned_at' => $a->countersigning_officer_id ? $this->now->subDays(380) : null,
                'officer_agrees' => true, 'acknowledged_at' => $this->now->subDays(375), 'acknowledge_due_on' => $this->now->subDays(372)->toDateString(),
                'score' => $avg, 'rating' => AppraisalRating::fromScore($avg), 'status' => AppraisalStatus::Completed, 'completed_at' => $this->now->subDays(375),
            ])->save();
        }
        $this->at(360, fn () => $s->close($cycle->fresh(), $this->hr));
    }

    /** This year's appraisal, open, with forms at every stage. */
    private function thisYear(AppraisalService $s): void
    {
        $year = $this->now->year;
        $cycle = $this->at(45, fn () => $s->saveCycle(null, ['year' => $year, 'self_due_on' => $this->now->subDays(14)->toDateString(), 'review_due_on' => $this->now->addDays(25)->toDateString(),
            'notes' => 'Reporting officers: please discuss the scores with each officer before sending the form on.'], $this->hr));
        $this->at(44, fn () => $s->open($cycle, $this->hr));
        $factors = array_keys(config('eoffice.appraisal_factors'));
        $self = ['duties' => 'Assessment of returns and follow-up of defaulters in my schedule.', 'achievements' => 'Cleared the backlog of returns for the first half of the year; trained two new officers on the e-Office.',
            'difficulties' => 'Shortage of vehicles for field visits.', 'training_needs' => 'Advanced spreadsheet skills; tax audit techniques.'];
        $disputed = false;
        foreach ($cycle->appraisals()->with('user')->orderBy('id')->get() as $i => $a) {
            $officer = $a->user;
            $reporting = $a->reporting_officer_id ? User::find($a->reporting_officer_id) : null;
            $countersigning = $a->countersigning_officer_id ? User::find($a->countersigning_officer_id) : null;
            $stage = $i % 8;
            if (! $officer || ! $reporting || $stage === 0) {
                continue; // not yet filled in (late)
            }
            if ($stage === 1) {
                $this->at(20, fn () => $s->saveSelf($a->fresh(), ['duties' => $self['duties']], false, $officer)); // a draft

                continue;
            }
            $this->at(22 - ($i % 5), fn () => $s->saveSelf($a->fresh(), $self, true, $officer));
            if ($stage === 2) {
                continue; // with the reporting officer
            }
            $base = [3, 4, 4, 3, 5, 2][$i % 6];
            $scores = [];
            foreach ($factors as $k => $f) {
                $scores[$f] = max(1, min(5, $base + (($i + $k) % 3 === 0 ? 1 : 0)));
            }
            $this->at(12 - ($i % 4), fn () => $s->report($a->fresh(), [
                'scores' => $scores, 'strengths' => 'Knows the work well and is willing to help colleagues.', 'improvements' => $base <= 3 ? 'Punctuality and meeting deadlines.' : 'Delegating more to junior staff.',
                'reporting_comments' => $base >= 4 ? 'A very good officer who has carried the unit this year.' : 'A satisfactory year; the officer should work on the points above.',
                'promotability' => $base >= 4 ? 'ready' : 'not_yet',
            ], $reporting));
            if ($stage === 3 && $countersigning) {
                continue; // with the countersigning officer
            }
            if ($countersigning && $a->fresh()->status === AppraisalStatus::Countersigning) {
                $differ = $i % 5 === 0;
                $this->at($stage === 4 ? 2 : 6, fn () => $s->countersign($a->fresh(), ! $differ, $differ ? (float) min(5, $base + 0.5) : null,
                    $differ ? 'The officer led the unit\'s returns drive; the score should be higher.' : 'I agree with the reporting officer.', $countersigning));
            }
            if ($stage === 4) {
                continue; // waiting for the officer to sign as seen
            }
            if ($stage === 7 && ! $disputed) {
                $disputed = true;
                $this->at(1, fn () => $s->acknowledge($a->fresh(), false, 'I was on approved leave for six weeks of the year; the attendance score does not take this into account.', $officer));

                continue;
            }
            $this->at(1, fn () => $s->acknowledge($a->fresh(), true, null, $officer));
        }
    }

    /** This year's promotion exercise: approved by the EC and put on the records in January. */
    private function promotionsThisYear(PromotionService $s): void
    {
        $year = $this->now->year;
        $exercise = $this->at(355, fn () => $s->create($year, $year.'-01-01', 'Promotions with effect from 1 January, subject to vacancies in the establishment.', $this->hr));
        $this->at(355, fn () => $s->findDue($exercise, $this->hr));
        foreach ($exercise->candidates()->orderBy('id')->get() as $i => $c) {
            if ($i >= 14) {
                $this->at(354, fn () => $s->remove($c, $this->hr)); // considered next year
            }
        }
        $this->recommendAll($s, $exercise, 353, 10);
        $this->at(350, fn () => $s->submit($exercise->fresh(), $this->hr));
        $struck = $exercise->candidates()->where('status', PromotionCandidateStatus::Recommended->value)->orderByDesc('id')->value('id');
        $this->at(345, fn () => $s->approve($exercise->fresh(), $struck ? [$struck] : [], $struck ? [$struck => 'Defer to next year: the post at the next grade is not yet vacant.'] : [], 'Approved as recommended, save one deferred.', $this->ec));
        $this->at(343, fn () => $s->implement($exercise->fresh(), $this->hr));
    }

    /** Next year's exercise, with the EC for approval. */
    private function promotionsNextYear(PromotionService $s): void
    {
        $year = $this->now->year + 1;
        $exercise = $this->at(8, fn () => $s->create($year, $year.'-01-01', null, $this->hr));
        $this->at(8, fn () => $s->findDue($exercise, $this->hr));
        $this->recommendAll($s, $exercise, 6, 12);
        $this->at(3, fn () => $s->submit($exercise->fresh(), $this->hr));
    }

    /** Recommends eligible officers (up to the number of vacancies); the others are not recommended, with the reason. */
    private function recommendAll(PromotionService $s, PromotionExercise $exercise, int $daysAgo, int $vacancies): void
    {
        $n = 0;
        foreach ($exercise->candidates()->orderBy('id')->get() as $i => $c) {
            $exam = $c->needsExam() ? 58 + ($i * 7) % 35 : null;
            $ok = $c->eligible && $n < $vacancies && ($exam === null || $exam >= 60);
            $this->at($daysAgo, fn () => $s->recommend($c, [
                'action' => $ok ? 'recommend' : 'not_recommend', 'to_grade' => $c->to_grade, 'exam_score' => $exam,
                'hr_note' => $ok ? null : (! $c->eligible ? 'Does not meet the conditions: '.mb_strtolower($c->shortfalls[0] ?? 'see the record').'.'
                    : ($exam !== null && $exam < 60 ? 'Did not pass the promotion examination.' : 'No vacancy at the next grade this year.')),
            ], $this->hr));
            $n += $ok ? 1 : 0;
        }
    }

    private function idCards(IdCardService $s): void
    {
        $staff = fn (string $id) => StaffRecord::where('file_number', 'DEMO-'.$id)->first();
        $user = fn (string $id) => User::where('staff_id', 'DEMO-'.$id)->first();
        foreach (['0010', '0011', '0012', '0013', '0014', '0016', '0017', '0018', '0019', '0020', '0021', '0030', '0031', '0036', '0041', '0046', '0055', '0056'] as $i => $id) {
            if ($record = $staff($id)) {
                $this->photo($record, $i);
            }
        }
        $issue = function (string $id, int $daysAgo) use ($s, $staff) {
            $record = $staff($id);
            if (! $record) {
                return null;
            }
            // HR's own card is handled by the Director of Human Capital Management
            $by = $record->user_id === $this->hr->id ? (User::where('staff_id', 'DEMO-0066')->first() ?? $this->hr) : $this->hr;
            $card = $this->at($daysAgo, fn () => $s->request($record, null, null, $by));
            $this->at($daysAgo, fn () => $s->markPrinted(collect([$card->fresh('staff')]), $by));
            $this->at(max(0, $daysAgo - 2), fn () => $s->handOver($card->fresh(), null, $by));

            return $card;
        };

        // In use
        foreach (['0010', '0011', '0013', '0016', '0017', '0019', '0020', '0030', '0031', '0036'] as $k => $id) {
            $issue($id, 300 - $k * 12);
        }
        // Expiring within the notice period
        $issue('0014', (int) round(4 * 365.25) - 18);
        // Reported lost: the old card stops at once; the replacement waits for HR
        if ($issue('0012', 500) && ($u = $user('0012'))) {
            $this->at(3, fn () => $s->request($staff('0012'), IdCardReason::Lost, 'Lost on the way back from a field visit to Daura on Friday.', $u));
        }
        // Replaced after damage
        if ($issue('0018', 700) && ($u = $user('0018'))) {
            $new = $this->at(40, fn () => $s->request($staff('0018'), IdCardReason::Damaged, 'The card cracked and the photo is peeling off.', $u));
            $this->at(38, fn () => $s->decide($new->fresh(), true, null, $this->hr));
            $this->at(33, fn () => $s->markPrinted(collect([$new->fresh('staff')]), $this->hr));
            $this->at(30, fn () => $s->handOver($new->fresh(), 'The damaged card was handed back.', $this->hr));
        }
        // Asked for by officers, waiting for HR
        foreach (['0041', '0046'] as $id) {
            if (($u = $user($id)) && ($r = $staff($id))) {
                $this->at(2, fn () => $s->request($r, null, 'I have not had a staff ID card since I joined.', $u));
            }
        }
        // Approved, to print (one officer still has no photo)
        foreach (['0021', '0047'] as $id) {
            if ($r = $staff($id)) {
                $this->at(5, fn () => $s->request($r, null, null, $this->hr));
            }
        }
        // Printed, not yet collected
        if ($r = $staff('0055')) {
            $card = $this->at(6, fn () => $s->request($r, null, null, $this->hr));
            $this->at(4, fn () => $s->markPrinted(collect([$card->fresh('staff')]), $this->hr));
        }
        // Declined
        if (($u = $user('0057')) && ($r = $staff('0057'))) {
            $card = $this->at(20, fn () => $s->request($r, null, 'Please make me a card.', $u));
            $this->at(18, fn () => $s->decide($card->fresh(), false, 'A passport photo is needed first: bring one to HR (Human Capital Management) and ask again.', $this->hr));
        }
        // Returned to HR
        if ($card = $issue('0056', 260)) {
            $this->at(15, fn () => $s->end($card->fresh(), IdCardStatus::Returned, 'Handed back on going on study leave abroad for two years.', $this->hr));
        }
    }

    /** A plain placeholder portrait (no real person). */
    private function photo(StaffRecord $record, int $i): void
    {
        $img = imagecreatetruecolor(300, 400);
        $bg = [[214, 228, 240], [232, 226, 212], [220, 236, 222], [236, 222, 230]][$i % 4];
        imagefill($img, 0, 0, imagecolorallocate($img, ...$bg));
        $tone = imagecolorallocate($img, 120 - ($i % 3) * 20, 90 - ($i % 3) * 15, 70 - ($i % 3) * 10);
        $cloth = imagecolorallocate($img, [30, 70, 40][$i % 3], [60, 110, 50][$i % 3], [110, 60, 90][$i % 3]);
        imagefilledellipse($img, 150, 420, 280, 240, $cloth);
        imagefilledellipse($img, 150, 165, 130, 160, $tone);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);
        $path = 'staff-photos/demo-'.strtolower($record->file_number).'.jpg';
        Storage::disk('local')->put($path, $bytes);
        $record->forceFill(['photo_path' => $path])->saveQuietly();
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
