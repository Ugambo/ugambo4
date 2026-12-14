<?php

namespace App\Services\Hr;

use App\Enums\AppraisalRating;
use App\Enums\AppraisalStatus;
use App\Enums\IdCardStatus;
use App\Enums\PromotionCandidateStatus;
use App\Enums\StaffStatus;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\IdCard;
use App\Models\PromotionCandidate;
use App\Models\PromotionExercise;
use App\Models\Setting;
use App\Models\StaffRecord;
use Illuminate\Support\Collection;

/**
 * Appraisal, promotion and ID card reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the
 * CSV and PDF exports. Filters: year (the appraisal year or promotion exercise).
 */
class HrCareerReportService
{
    public const REPORTS = [
        'appraisal' => ['Appraisal progress', 'The year\'s appraisals by department: completed, in progress and late, the average score and the spread of ratings.', 'appraisal'],
        'ratings' => ['Appraisal results', 'Every completed appraisal of the year with the score, the rating and the reporting officer\'s view on promotion. Confidential.', 'appraisal'],
        'promotions' => ['Promotion exercise', 'The officers on the year\'s promotion list: where they stood, the examination, HR\'s recommendation and the outcome.', 'promotion'],
        'id-cards' => ['ID cards', 'Cards by status, cards expiring soon, cards still held by officers who have left, and officers in service without a card, as at today.', 'id_cards'],
    ];

    /** Reports that use the year. */
    public const BY_YEAR = ['appraisal', 'ratings', 'promotions'];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'appraisal' => $this->appraisal($f),
            'ratings' => $this->ratings($f),
            'promotions' => $this->promotions($f),
            'id-cards' => $this->idCards(),
        };
    }

    private function appraisal(array $f): array
    {
        $cycle = AppraisalCycle::where('year', $f['year'])->first();
        $list = $cycle ? $cycle->appraisals()->with('directorate', 'cycle')->get() : collect();
        $done = fn (Collection $g) => $g->where('status', AppraisalStatus::Completed);
        $row = fn (Collection $g, string $name) => [
            $name, $g->whereNotIn('status', [AppraisalStatus::Cancelled])->count(), $done($g)->count(),
            $g->filter(fn ($a) => $a->status->isOpen())->count(), $g->filter->isLate()->count(), $g->where('status', AppraisalStatus::Lapsed)->count(),
            ($n = $done($g)->whereNotNull('score'))->isNotEmpty() ? number_format($n->avg(fn ($a) => (float) $a->score), 2) : '—',
        ];
        $stages = collect([AppraisalStatus::SelfAssessment, AppraisalStatus::Reporting, AppraisalStatus::Countersigning, AppraisalStatus::Acknowledging, AppraisalStatus::Disputed])
            ->map(fn ($s) => [$s->label(), $list->where('status', $s)->count(), $list->where('status', $s)->filter->isLate()->count()])->values()->all();
        $completed = $done($list);

        return ['tables' => [
            ['title' => $cycle ? 'Appraisal '.$cycle->year.' ('.$cycle->status->label().')' : 'No appraisal for '.$f['year'],
                'rows' => $list->groupBy(fn ($a) => $a->directorate?->name ?? '—')->sortKeys()->map($row)->values()->all(),
                'columns' => [['Department', 'left'], ['Officers', 'right'], ['Completed', 'right'], ['In progress', 'right'], ['Late', 'right'], ['Not completed', 'right'], ['Average score', 'right']],
                'foot' => $row($list, 'Total'),
                'note' => $cycle ? 'Self-assessments were due by '.$cycle->self_due_on->format('j M Y').' and reporting officers by '.$cycle->review_due_on->format('j M Y').'.' : null],
            ['title' => 'Where the forms are', 'rows' => $stages, 'columns' => [['Stage', 'left'], ['Appraisals', 'right'], ['Late', 'right']]],
            ['title' => 'Ratings of completed appraisals', 'rows' => collect(AppraisalRating::cases())->map(fn ($r) => [
                $r->label().' ('.number_format($r->lowestScore(), 1).' and above)', $c = $completed->where('rating', $r)->count(), $completed->count() ? round($c / $completed->count() * 100).'%' : '—',
            ])->all(), 'columns' => [['Rating', 'left'], ['Officers', 'right'], ['Share', 'right']], 'foot' => ['Total', $completed->count(), '']],
        ]];
    }

    private function ratings(array $f): array
    {
        $list = Appraisal::query()->with('staff', 'directorate', 'reportingOfficer')->where('status', AppraisalStatus::Completed->value)
            ->whereHas('cycle', fn ($q) => $q->where('year', $f['year']))->orderByDesc('score')->get();

        return ['tables' => [[
            'title' => 'Completed appraisals, '.$f['year'], 'rows' => $list->map(fn ($a) => [
                ['text' => $a->staff?->displayName() ?? '—', 'url' => route('hr.appraisals.show', $a)], $a->staff?->file_number, $a->directorate?->name,
                PromotionCandidate::gradeLabel($a->grade_level), number_format((float) $a->score, 2), $a->rating?->label(), $a->promotability?->label(),
                $a->officer_agrees === false ? 'Disagreed' : '',
            ])->values()->all(),
            'columns' => [['Officer', 'left'], ['File no.', 'left'], ['Department', 'left'], ['Grade', 'left'], ['Score', 'right'], ['Rating', 'left'], ['Promotion', 'left'], ['', 'left']],
            'note' => $list->count().' completed; average '.($list->isNotEmpty() ? number_format($list->avg(fn ($a) => (float) $a->score), 2) : '—').'.',
        ]]];
    }

    private function promotions(array $f): array
    {
        $exercise = PromotionExercise::where('year', $f['year'])->first();
        $list = $exercise ? $exercise->candidates()->with('staff', 'directorate')->get()->sortBy(fn ($c) => [-(int) $c->from_grade, $c->staff?->surname]) : collect();
        $count = fn (Collection $g, PromotionCandidateStatus ...$s) => $g->filter(fn ($c) => in_array($c->status, $s, true))->count();
        $row = fn (Collection $g, string $name) => [
            $name, $g->count(), $g->where('eligible', true)->count(),
            $count($g, PromotionCandidateStatus::Recommended, PromotionCandidateStatus::Approved, PromotionCandidateStatus::NotApproved, PromotionCandidateStatus::Promoted),
            $count($g, PromotionCandidateStatus::Approved, PromotionCandidateStatus::Promoted), $count($g, PromotionCandidateStatus::Promoted),
        ];

        return ['tables' => [
            ['title' => $exercise ? 'Promotion '.$exercise->year.', effective '.$exercise->effective_on->format('j M Y').' ('.$exercise->status->label().')' : 'No promotion exercise for '.$f['year'],
                'rows' => $list->groupBy(fn ($c) => $c->directorate?->name ?? '—')->sortKeys()->map($row)->values()->all(),
                'columns' => [['Department', 'left'], ['Listed', 'right'], ['Meeting every condition', 'right'], ['Recommended', 'right'], ['Approved', 'right'], ['Promoted', 'right']],
                'foot' => $row($list, 'Total')],
            ['title' => 'Officers', 'rows' => $list->map(fn ($c) => [
                ['text' => $c->staff?->displayName() ?? '—', 'url' => route('hr.promotions.candidates.show', $c)], $c->directorate?->name,
                PromotionCandidate::gradeLabel($c->from_grade).' → '.PromotionCandidate::gradeLabel($c->to_grade), $c->years_on_grade !== null ? number_format((float) $c->years_on_grade, 1) : '—',
                $c->appraisal_score !== null ? number_format((float) $c->appraisal_score, 2) : '—', $c->exam_score !== null ? number_format((float) $c->exam_score, 0) : '—',
                $c->eligible ? 'Yes' : implode('; ', (array) $c->shortfalls), $c->status->label(),
            ])->values()->all(),
                'columns' => [['Officer', 'left'], ['Department', 'left'], ['Grade', 'left'], ['Years on grade', 'right'], ['Appraisal', 'right'], ['Exam', 'right'], ['Meets every condition', 'left'], ['Outcome', 'left']]],
        ]];
    }

    private function idCards(): array
    {
        $notice = (int) Setting::get('id_card_notice_days', 30);
        $counts = IdCard::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $expiring = IdCard::with('staff.directorate')->where('status', IdCardStatus::Issued->value)->whereDate('expires_on', '<=', today()->addDays($notice))->orderBy('expires_on')->get();
        $leavers = IdCard::with('staff.directorate')->where('status', IdCardStatus::Issued->value)
            ->whereHas('staff', fn ($s) => $s->withTrashed()->whereNotIn('status', [StaffStatus::Active->value, StaffStatus::Suspended->value]))->get();
        $without = StaffRecord::with('directorate')->where('status', StaffStatus::Active->value)
            ->whereDoesntHave('idCards', fn ($q) => $q->whereIn('status', [IdCardStatus::Requested->value, IdCardStatus::Approved->value, IdCardStatus::Printed->value, IdCardStatus::Issued->value]))
            ->rollOrder()->get();
        $card = fn ($c) => ['text' => $c->number ?? '—', 'url' => route('hr.id-cards.show', $c)];

        return ['tables' => [
            ['title' => 'Cards by status', 'rows' => collect(IdCardStatus::cases())->map(fn ($s) => [$s->label(), (int) ($counts[$s->value] ?? 0)])->filter(fn ($r) => $r[1] > 0)->values()->all(),
                'columns' => [['Status', 'left'], ['Cards', 'right']], 'foot' => ['Total', (int) $counts->sum()]],
            ['title' => 'Expired or expiring within '.$notice.' days', 'rows' => $expiring->map(fn ($c) => [$card($c), $c->staff?->displayName(), $c->staff?->directorate?->name, $c->expires_on->format('j M Y'), $c->isExpired() ? 'Expired' : 'Expiring'])->values()->all(),
                'columns' => [['Card', 'left'], ['Officer', 'left'], ['Department', 'left'], ['Expires', 'left'], ['', 'left']]],
            ['title' => 'Still held by officers who have left', 'rows' => $leavers->map(fn ($c) => [$card($c), $c->staff?->displayName(), $c->staff?->status?->label(), $c->staff?->status_date?->format('j M Y') ?? ''])->values()->all(),
                'columns' => [['Card', 'left'], ['Officer', 'left'], ['Left as', 'left'], ['Date', 'left']], 'note' => 'Record each card returned, or withdrawn if it cannot be recovered; until then it shows as not valid when checked, because its holder has left.'],
            ['title' => 'In service without a card', 'rows' => $without->map(fn ($s) => [$s->displayName(), $s->file_number, $s->directorate?->name, $s->photo_path ? 'Yes' : 'No photo yet'])->values()->all(),
                'columns' => [['Officer', 'left'], ['File no.', 'left'], ['Department', 'left'], ['Photo on record', 'left']]],
        ]];
    }
}
