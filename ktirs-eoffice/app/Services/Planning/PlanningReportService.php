<?php

namespace App\Services\Planning;

use App\Models\AnnualPlan;
use App\Models\DataRequest;
use App\Models\PlanUpdate;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;

/** Planning's reports: the plan and where each activity stands, the progress reported, and requests for data. */
class PlanningReportService
{
    public const REPORTS = [
        'plan' => ['The annual plan', 'Every activity of the plan for the year of the end date, by unit, with where it stands.'],
        'progress' => ['Progress reported', 'The reports units made on their activities in the dates.'],
        'data-requests' => ['Requests for data', 'Requests received in the dates, who asked, and how long the answer took.'],
    ];

    public function build(string $report, array $f): array
    {
        return ['title' => self::REPORTS[$report][0], 'intro' => self::REPORTS[$report][1]] + match ($report) {
            'plan' => $this->plan($f),
            'progress' => $this->progress($f),
            'data-requests' => $this->requests($f),
        };
    }

    private function plan(array $f): array
    {
        $year = CarbonImmutable::parse($f['to'])->year;
        $plan = AnnualPlan::with('activities.directorate', 'activities.updates')->where('year', $year)->first();
        $rows = $plan ? $plan->activities->map(fn ($a) => [
            $a->directorate?->abbreviation ?? '—', $a->objective, $a->title, $a->target ?? '', $a->quarters(),
            $a->status->label().($a->setRelation('plan', $plan)->isLate() ? ' (past its quarter)' : ''), $a->progress.'%', (string) ($a->updates->first()?->note ?? ''),
        ])->all() : [];

        return ['tables' => [[
            'title' => $plan ? $plan->title.' ('.mb_strtolower($plan->status->label()).')' : 'No plan for '.$year, 'rows' => $rows,
            'columns' => [['Unit', 'left'], ['Objective', 'left'], ['Activity', 'left'], ['Target', 'left'], ['When', 'left'], ['Status', 'left'], ['Progress', 'right'], ['Latest report', 'left']],
            'foot' => $plan && $rows ? ['', '', $plan->activities->count().' activities', '', '', '', round($plan->activities->avg('progress')).'%', ''] : null, 'note' => null,
        ]]];
    }

    private function progress(array $f): array
    {
        $rows = PlanUpdate::with('activity.directorate', 'user')->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->orderBy('created_at')->get()
            ->map(fn (PlanUpdate $u) => [$u->created_at->format('j M Y'), $u->activity->directorate?->abbreviation ?? '—', $u->activity->title, 'Q'.$u->quarter,
                $u->status->label(), $u->progress.'%', $u->note, $u->user?->name])->all();

        return ['tables' => [[
            'title' => 'Reports', 'rows' => $rows,
            'columns' => [['Date', 'left'], ['Unit', 'left'], ['Activity', 'left'], ['Quarter', 'left'], ['Status', 'left'], ['Progress', 'right'], ['Note', 'left'], ['By', 'left']],
            'foot' => null, 'note' => null,
        ]]];
    }

    private function requests(array $f): array
    {
        $list = DataRequest::with('requester', 'directorate', 'assignee')->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->orderBy('created_at')->get();
        $rows = $list->map(fn (DataRequest $r) => [$r->number, $r->created_at->format('j M Y'), $r->isExternal() ? 'Outside' : 'Internal', $r->from(), $r->subject,
            $r->needed_by?->format('j M Y') ?? '', $r->status->label(), $r->closed_at ? (string) WorkingDays::between($r->created_at, $r->closed_at) : '',
            $r->assignee?->name ?? ''])->all();
        $closed = $list->filter(fn ($r) => $r->closed_at);

        return ['tables' => [[
            'title' => 'Requests', 'rows' => $rows,
            'columns' => [['Number', 'left'], ['Received', 'left'], ['From', 'left'], ['Who', 'left'], ['Subject', 'left'], ['Needed by', 'left'], ['Status', 'left'], ['Working days', 'right'], ['Prepared by', 'left']],
            'foot' => $rows ? [$list->count().' requests', '', $list->filter->isExternal()->count().' from outside', '', '', '', $closed->count().' closed',
                $closed->isNotEmpty() ? 'avg '.round($closed->avg(fn ($r) => WorkingDays::between($r->created_at, $r->closed_at)), 1) : '', ''] : null,
            'note' => null,
        ]]];
    }
}
