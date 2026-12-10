<?php

namespace App\Services\Hr;

use App\Enums\DisciplineCategory;
use App\Enums\DisciplinePenalty;
use App\Enums\DisciplineStatus;
use App\Enums\NominationStatus;
use App\Enums\TrainingProgrammeStatus;
use App\Models\DisciplinaryCase;
use App\Models\Setting;
use App\Models\TrainingNomination;
use App\Models\TrainingPlan;
use App\Models\TrainingProgramme;
use App\Support\WorkingDays;
use Illuminate\Support\Collection;

/**
 * Discipline and training reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the
 * CSV and PDF exports. Filters: from, to (dates), year (the training plan) and user.
 */
class HrCasesReportService
{
    public const REPORTS = [
        'discipline' => ['Disciplinary cases', 'Queries issued in the period by department and by category, how they ended, the penalties imposed in the period, and the cases running late today.', 'discipline'],
        'training' => ['Training plan delivery', 'The year\'s training programmes: places, who was approved, who attended, reports back and the cost.', 'training'],
        'participation' => ['Training by department', 'Nominations for programmes starting in the period, by department: approved, attended, absent and reports back.', 'training'],
        'reports-back' => ['Reports back outstanding', 'Officers who attended training and have not yet had their report back accepted, as at today.', 'training'],
    ];

    /** Reports that use the year, not the from and to dates. */
    public const BY_YEAR = ['training'];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'discipline' => $this->discipline($f),
            'training' => $this->training($f),
            'participation' => $this->participation($f),
            'reports-back' => $this->reportsBack(),
        };
    }

    private function discipline(array $f): array
    {
        $cases = DisciplinaryCase::query()->with('directorate', 'staff')
            ->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $row = fn (Collection $g, string $name) => [
            $name, $g->count(), $g->filter(fn ($c) => $c->status->isOpen())->count(),
            $g->filter(fn ($c) => $c->status === DisciplineStatus::Closed && ($c->finalPenalty() === null || $c->finalPenalty() === DisciplinePenalty::None))->count(),
            $g->filter(fn ($c) => $c->status === DisciplineStatus::Closed && $c->finalPenalty() && $c->finalPenalty() !== DisciplinePenalty::None)->count(),
            $g->where('status', DisciplineStatus::Withdrawn)->count(), $g->whereNotNull('appealed_at')->count(),
        ];
        $columns = [['Queries', 'right'], ['Still open', 'right'], ['Closed, no penalty', 'right'], ['Closed with a penalty', 'right'], ['Withdrawn', 'right'], ['Appealed', 'right']];

        $decided = DisciplinaryCase::query()->whereNotNull('decided_at')->whereBetween('decided_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $penalties = collect(DisciplinePenalty::cases())->map(fn ($p) => [$p->label(), $decided->filter(fn ($c) => $c->finalPenalty() === $p)->count()])
            ->filter(fn ($r) => $r[1] > 0)->values()->all();

        $chaseAfter = (int) Setting::get('discipline_decision_days', 5);
        $late = DisciplinaryCase::query()->open()->with('staff', 'directorate')->orderBy('updated_at')->get()->filter(fn ($c) => $c->isReplyOverdue()
            || (in_array($c->status, [DisciplineStatus::Replied, DisciplineStatus::Decision, DisciplineStatus::Appeal], true)
                && WorkingDays::add($c->updated_at->copy()->startOfDay(), $chaseAfter)->lt(today())))
            ->map(fn ($c) => [
                ['text' => $c->number, 'url' => route('hr.discipline.show', $c)], $c->staff?->displayName(), $c->directorate?->name, $c->status->label(),
                $c->isReplyOverdue() ? 'Reply due '.$c->reply_due_on->format('j M Y') : 'Waiting since '.$c->updated_at->format('j M Y'),
            ])->values()->all();

        return ['tables' => [
            ['title' => 'By department', 'rows' => $cases->groupBy(fn ($c) => $c->directorate?->name ?? '—')->sortKeys()->map($row)->values()->all(),
                'columns' => [['Department', 'left'], ...$columns], 'foot' => $row($cases, 'Total')],
            ['title' => 'By category', 'rows' => collect(DisciplineCategory::cases())->map(fn ($c) => $row($cases->where('category', $c), $c->label()))
                ->filter(fn ($r) => $r[1] > 0)->values()->all(), 'columns' => [['Category', 'left'], ...$columns]],
            ['title' => 'Penalties decided in the period', 'rows' => $penalties, 'columns' => [['Penalty (after any appeal)', 'left'], ['Cases', 'right']],
                'foot' => ['Total', $decided->count()]],
            ['title' => 'Running late today', 'rows' => $late, 'columns' => [['Case', 'left'], ['Officer', 'left'], ['Department', 'left'], ['Stage', 'left'], ['', 'left']],
                'note' => 'A case is late when the reply is overdue, or it has waited more than '.$chaseAfter.' working days for the next step.'],
        ]];
    }

    private function training(array $f): array
    {
        $plan = TrainingPlan::where('year', $f['year'])->first();
        $programmes = $plan ? $plan->programmes()->with('nominations')->orderBy('starts_on')->get() : collect();
        $attended = [NominationStatus::Attended, NominationStatus::Reported, NominationStatus::Completed];
        $row = fn ($p) => [
            ['text' => $p->title, 'url' => route('hr.training.programmes.show', $p)], $p->kind->label(), $p->dates(), $p->status->label(),
            $p->places ?? '—', $p->nominations->filter(fn ($n) => $n->status->holdsPlace() || $n->status === NominationStatus::Absent)->count(),
            $p->nominations->filter(fn ($n) => in_array($n->status, $attended, true))->count(), $p->nominations->where('status', NominationStatus::Absent)->count(),
            $p->nominations->where('status', NominationStatus::Completed)->count(), self::money($this->cost($p)),
        ];
        $live = $programmes->where('status', '!=', TrainingProgrammeStatus::Cancelled);
        $all = $live->flatMap->nominations;

        return ['tables' => [[
            'title' => $plan ? 'Training plan '.$plan->year.' ('.$plan->status->label().')' : 'No training plan for '.$f['year'],
            'rows' => $programmes->map($row)->values()->all(),
            'columns' => [['Programme', 'left'], ['Kind', 'left'], ['Dates', 'left'], ['Status', 'left'], ['Places', 'right'], ['Approved', 'right'],
                ['Attended', 'right'], ['Absent', 'right'], ['Report accepted', 'right'], ['Cost (₦)', 'right']],
            'foot' => ['Total', '', '', $live->where('status', TrainingProgrammeStatus::Completed)->count().' of '.$live->count().' held', $live->sum('places'),
                $all->filter(fn ($n) => $n->status->holdsPlace() || $n->status === NominationStatus::Absent)->count(),
                $all->filter(fn ($n) => in_array($n->status, $attended, true))->count(), $all->where('status', NominationStatus::Absent)->count(),
                $all->where('status', NominationStatus::Completed)->count(), self::money($live->sum(fn ($p) => $this->cost($p)))],
            'note' => 'Cost is the cost per head times the officers approved (or who attended, once the programme has been held). Cancelled programmes are not counted in the totals.',
        ]]];
    }

    private function participation(array $f): array
    {
        $list = TrainingNomination::query()->with('staff.directorate', 'programme')
            ->whereHas('programme', fn ($q) => $q->whereBetween('starts_on', [$f['from'], $f['to']])->where('status', '!=', TrainingProgrammeStatus::Cancelled->value))
            ->get();
        $attended = [NominationStatus::Attended, NominationStatus::Reported, NominationStatus::Completed];
        $row = fn (Collection $g, string $name) => [
            $name, $g->whereNotIn('status', [NominationStatus::Withdrawn])->count(),
            $g->filter(fn ($n) => $n->status->holdsPlace() || $n->status === NominationStatus::Absent)->count(),
            $g->where('status', NominationStatus::Declined)->count(), $g->filter(fn ($n) => in_array($n->status, $attended, true))->count(),
            $g->where('status', NominationStatus::Absent)->count(), $g->whereIn('status', [NominationStatus::Attended, NominationStatus::Reported])->count(),
            $g->where('status', NominationStatus::Completed)->count(),
        ];
        $columns = [['Put forward', 'right'], ['Approved', 'right'], ['Not approved', 'right'], ['Attended', 'right'], ['Absent', 'right'], ['Report outstanding', 'right'], ['Completed', 'right']];

        return ['tables' => [
            ['title' => 'By department', 'rows' => $list->groupBy(fn ($n) => $n->staff?->directorate?->name ?? '—')->sortKeys()->map($row)->values()->all(),
                'columns' => [['Department', 'left'], ...$columns], 'foot' => $row($list, 'Total')],
            ['title' => 'By programme', 'rows' => $list->groupBy('training_programme_id')->map(fn ($g) => $row($g, $g->first()->programme->title))
                ->sortBy(0)->values()->all(), 'columns' => [['Programme', 'left'], ...$columns]],
        ]];
    }

    private function reportsBack(): array
    {
        $list = TrainingNomination::query()->whereIn('status', [NominationStatus::Attended->value, NominationStatus::Reported->value])
            ->with('staff.directorate', 'programme')->orderBy('report_due_on')->get();
        $rows = $list->map(fn ($n) => [
            ['text' => $n->staff?->displayName() ?? '—', 'url' => route('hr.training.nominations.show', $n)], $n->staff?->directorate?->name, $n->programme->title,
            $n->programme->ends_on->format('j M Y'), $n->report_due_on?->format('j M Y') ?? '—',
            $n->status === NominationStatus::Reported ? 'Sent; with HR' : ($n->isReportOverdue() ? $n->report_due_on->diffInDays(today()).' days late' : 'Not yet due'),
        ])->values()->all();

        return ['tables' => [[
            'title' => 'Reports back', 'rows' => $rows,
            'columns' => [['Officer', 'left'], ['Department', 'left'], ['Programme', 'left'], ['Ended', 'left'], ['Report due', 'left'], ['', 'left']],
            'note' => $list->filter->isReportOverdue()->count().' of '.$list->count().' past the date the report was due.',
        ]]];
    }

    private function cost(TrainingProgramme $p): float
    {
        $statuses = $p->status === TrainingProgrammeStatus::Completed
            ? [NominationStatus::Attended, NominationStatus::Reported, NominationStatus::Completed]
            : [NominationStatus::Approved, NominationStatus::Attended, NominationStatus::Reported, NominationStatus::Completed];

        return (float) $p->cost_per_head * $p->nominations->filter(fn ($n) => in_array($n->status, $statuses, true))->count();
    }

    private static function money(float $v): string
    {
        return number_format($v, 2);
    }
}
