<?php

namespace App\Console\Commands;

use App\Enums\DataRequestStatus;
use App\Enums\PlanStatus;
use App\Models\AnnualPlan;
use App\Models\DataRequest;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\HrAccess;
use App\Support\PlanningAccess;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Weekday mornings, for Planning: at the start of each quarter, and again on the last day allowed, tells the head of
 * each unit which of its plan activities still need a report for the quarter just ended; tells officers of requests
 * for data due tomorrow or late; tells approvers of data waiting more than two working days for approval; and, on
 * Mondays, reminds the Executive Chairman of a plan waiting for approval.
 */
class PlanningReminders extends Command
{
    protected $signature = 'planning:reminders';

    protected $description = 'Reminders for Planning: quarterly progress reports, requests for data due, approvals waiting';

    public function handle(): int
    {
        $sent = $this->quarterReports() + $this->dataRequests();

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
