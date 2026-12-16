<?php

namespace App\Console\Commands;

use App\Enums\DataRequestStatus;
use App\Enums\PlanStatus;
use App\Models\AnnualPlan;
use App\Models\DataRequest;
use App\Models\ResearchProject;
use App\Models\RevenueForecast;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Planning\KpiService;
use App\Support\HrAccess;
use App\Support\PlanningAccess;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Weekday mornings, for Planning: at the start of each quarter, and again on the last day allowed, tells the head of
 * each unit which of its plan activities still need a report for the quarter just ended; tells officers of requests
 * for data due tomorrow or late; tells approvers of data waiting more than two working days for approval; and, on
 * Mondays, reminds the Executive Chairman of a plan waiting for approval. Indicator readings: the officer answerable
 * hears on the day a reading falls due, and on Mondays while it is late; PRS hear of the late ones on Mondays. Also on
 * Mondays: research past its end (to the lead), proposals, reports and forecasts waiting (to the approver).
 */
class PlanningReminders extends Command
{
    protected $signature = 'planning:reminders';

    protected $description = 'Reminders for Planning: quarterly progress reports, requests for data due, approvals waiting';

    public function handle(): int
    {
        $sent = $this->quarterReports() + $this->dataRequests() + $this->kpiReadings();
        if (today()->isMonday()) {
            $sent += $this->research() + $this->forecasts();
        }

        if (today()->isMonday() && ($plan = AnnualPlan::where('status', PlanStatus::Submitted->value)->where('submitted_at', '<', WorkingDays::overdueCutoff(5))->first())) {
            HrAccess::chairman()?->notify(new OfficeNotice('Annual plan waiting for you', $plan->title.' was sent for approval on '.$plan->submitted_at->format('j M Y').'.', 'planning.plans.show', ['plan' => $plan->id]));
            $sent++;
        }

        $this->info("Sent {$sent} notice(s).");

        return self::SUCCESS;
    }

    private function quarterReports(): int
    {
        $start = CarbonImmutable::today()->firstOfQuarter();
        $first = $start;
        while ($first->isWeekend()) {
            $first = $first->addDay();
        }
        $last = $start->addDays((int) Setting::get('plan_update_days', 10) - 1);
        while ($last->isWeekend()) {
            $last = $last->addDay();
        }
        if (! today()->isSameDay($first) && ! today()->isSameDay($last)) {
            return 0;
        }
        $ended = $start->subDay();
        $quarter = (int) ceil($ended->month / 3);
        $plan = AnnualPlan::where('year', $ended->year)->where('status', PlanStatus::Approved->value)->first();
        if (! $plan) {
            return 0;
        }
        $missing = $plan->activities()->with('directorate')->whereNotIn('status', ['done', 'dropped'])
            ->where('starts_quarter', '<=', $quarter)->where('ends_quarter', '>=', $quarter)
            ->whereDoesntHave('updates', fn ($q) => $q->where('quarter', $quarter))->get();
        $sent = 0;
        foreach ($missing->groupBy('directorate_id') as $list) {
            $head = User::find($list->first()->directorate?->head_user_id);
            if ($head?->is_active) {
                $head->notify(new OfficeNotice('Report progress on the annual plan', $list->count().' activit'.($list->count() === 1 ? 'y' : 'ies').' of '.$list->first()->directorate->name.' need a report for Q'.$quarter.' by '.$last->format('j M').'.',
                    'planning.plans.show', ['plan' => $plan->id]));
                $sent++;
            }
        }
        if ($missing->isNotEmpty() && today()->isSameDay($last)) {
            foreach (PlanningAccess::officers() as $u) {
                $u->notify(new OfficeNotice('Plan reports still missing', $missing->count().' activities in '.$missing->pluck('directorate_id')->unique()->count().' units have no report for Q'.$quarter.'.', 'planning.reports', ['report' => 'plan']));
                $sent++;
            }
        }

        return $sent;
    }

    private function kpiReadings(): int
    {
        $sent = 0;
        $today = CarbonImmutable::today();
        $items = collect(KpiService::outstanding())->filter(fn ($r) => $r['due']->isSameDay($today) || ($r['late'] && $today->isMonday()));
        foreach ($items->groupBy(fn ($r) => $r['kpi']->answerable()?->id ?? 0) as $id => $list) {
            $to = $id ? [User::find($id)] : PlanningAccess::officers()->all();
            $late = $list->where('late', true)->count();
            foreach (array_filter($to) as $u) {
                $u->notify(new OfficeNotice('Indicator readings to record', $list->count().' reading(s) to record'.($late ? ", {$late} late" : ', due today').': '.$list->map(fn ($r) => $r['kpi']->code.' '.$r['label'])->take(5)->join(', ').'.',
                    'planning.kpis.index', []));
                $sent++;
            }
        }
        $late = collect(KpiService::outstanding())->where('late', true);
        if ($today->isMonday() && $late->isNotEmpty()) {
            foreach (PlanningAccess::officers() as $u) {
                $u->notify(new OfficeNotice('Indicator readings late', $late->count().' reading(s) for '.$late->pluck('kpi.id')->unique()->count().' indicator(s) are late.', 'planning.kpis.index', []));
                $sent++;
            }
        }

        return $sent;
    }

    private function research(): int
    {
        $sent = 0;
        foreach (ResearchProject::whereIn('status', ['approved', 'in_progress'])->whereNotNull('ends_on')->where('ends_on', '<', today()->toDateString())->with('lead')->get() as $p) {
            if ($p->lead?->is_active) {
                $p->lead->notify(new OfficeNotice('Research past its end date', $p->number.': '.$p->title.' was to end on '.$p->ends_on->format('j M Y').'. Send the report, or ask for the dates to be changed.', 'planning.research.show', ['project' => $p->id], $p->number));
                $sent++;
            }
        }
        $cutoff = WorkingDays::overdueCutoff(5);
        $waiting = ResearchProject::with('creator')->where(fn ($q) => $q->where(fn ($w) => $w->where('status', 'proposed')->where('created_at', '<', $cutoff))
            ->orWhere(fn ($w) => $w->where('status', 'report_submitted')->where('submitted_at', '<', $cutoff)))->get();
        foreach ($waiting->groupBy(fn ($p) => PlanningAccess::researchApprover($p->creator)?->id ?? 0) as $id => $list) {
            if ($id && ($u = User::find($id))?->is_active) {
                $u->notify(new OfficeNotice('Research waiting for you', $list->count().' research proposal(s) or report(s) are waiting for your decision.', 'planning.research.index', ['status' => 'open']));
                $sent++;
            }
        }

        return $sent;
    }

    private function forecasts(): int
    {
        $sent = 0;
        foreach (RevenueForecast::with('preparer')->where('status', 'submitted')->where('submitted_at', '<', WorkingDays::overdueCutoff(5))->get() as $f) {
            $u = PlanningAccess::forecastApprover($f->preparer);
            if ($u?->is_active) {
                $u->notify(new OfficeNotice('Revenue forecast waiting for you', $f->title.' was sent for approval on '.$f->submitted_at->format('j M Y').'.', 'planning.forecasts.show', ['forecast' => $f->id], $f->number));
                $sent++;
            }
        }

        return $sent;
    }

    private function dataRequests(): int
    {
        $sent = 0;
        $open = DataRequest::whereIn('status', [DataRequestStatus::New->value, DataRequestStatus::InProgress->value, DataRequestStatus::Approved->value])
            ->whereNotNull('needed_by')->where('needed_by', '<', today()->addDays(2)->toDateString())->with('assignee')->get();
        foreach ($open->groupBy(fn ($r) => $r->assigned_to ?: 0) as $id => $list) {
            $to = $id ? collect([$list->first()->assignee])->filter(fn ($u) => $u?->is_active) : PlanningAccess::officers();
            $late = $list->filter->isLate()->count();
            foreach ($to as $u) {
                $u->notify(new OfficeNotice('Requests for data due', $list->count().' request(s) due by tomorrow'.($late ? ", {$late} already late" : '').'.', 'planning.requests.index', ['status' => $id ? 'mine' : 'open']));
                $sent++;
            }
        }
        $waiting = DataRequest::where('status', DataRequestStatus::AwaitingApproval->value)->where('updated_at', '<', WorkingDays::overdueCutoff(2))->get()->groupBy('approver_id');
        foreach ($waiting as $id => $list) {
            User::find($id)?->notify(new OfficeNotice('Data waiting for your approval', $list->count().' request(s) for data are waiting for you to approve their release.', 'planning.requests.index', ['status' => 'awaiting_approval']));
            $sent++;
        }

        return $sent;
    }
}
