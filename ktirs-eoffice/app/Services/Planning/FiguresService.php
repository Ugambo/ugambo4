<?php

namespace App\Services\Planning;

use App\Enums\ActivityStatus;
use App\Enums\DataRequestStatus;
use App\Enums\IncidentStatus;
use App\Enums\NtrReturnStatus;
use App\Enums\ReturnStatus;
use App\Models\AnnualPlan;
use App\Models\DataRequest;
use App\Models\Document;
use App\Models\IctTicket;
use App\Models\InternalAuditFinding;
use App\Models\LeaveRecord;
use App\Models\MeetingAction;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Models\PurchaseRequest;
use App\Models\ReplyTracker;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\RevenueTarget;
use App\Models\SecurityIncident;
use App\Models\StaffRecord;
use App\Models\TravelRequest;
use App\Services\Revenue\RevenueReportService;
use Carbon\CarbonImmutable;

/**
 * One page of figures for the Executive Chairman: revenue against target (from the offices' accepted returns),
 * non-tax revenue from the MDAs, the annual plan, and the office work waiting across the Service. Nothing is
 * typed in here: every figure comes from the registers of the other modules, as they stand.
 */
class FiguresService
{
    /** @return array{title: string, intro: string, tiles: array, tables: array} */
    public function build(int $year, int $month): array
    {
        $period = CarbonImmutable::create($year, $month, 1);
        [$revenueTiles, $revenueTable] = $this->revenue($year, $month);
        [$ntrTiles, $ntrTable] = $this->nonTax($year, $month);
        [$planTiles, $planTable] = $this->plan($year);
        $work = $this->officeWork();

        return [
            'title' => 'Figures for the Executive Chairman: '.$period->format('F Y'),
            'intro' => 'Revenue counts only returns accepted by Revenue Accounting; non-tax revenue counts only MDA returns accepted by Non-Tax Revenue. Office work is as it stands today.',
            'tiles' => array_merge($revenueTiles, $ntrTiles, $planTiles),
            'work' => $work,
            'tables' => array_values(array_filter([$revenueTable, $ntrTable, $planTable, [
                'title' => 'Office work waiting (today)', 'rows' => array_map(fn ($w) => [$w['label'], number_format($w['value']), $w['note']], $work),
                'columns' => [['', 'left'], ['Number', 'right'], ['', 'left']], 'foot' => null, 'note' => null,
            ]])),
        ];
    }

    private function revenue(int $year, int $month): array
    {
        $accepted = RevenueReturn::where('year', $year)->where('status', ReturnStatus::Accepted->value);
        $monthCollected = (float) (clone $accepted)->where('month', $month)->sum('total_collected');
        $ytdCollected = (float) (clone $accepted)->where('month', '<=', $month)->sum('total_collected');
        $monthTarget = (float) RevenueTarget::where('year', $year)->where('month', $month)->sum('amount');
        $ytdTarget = (float) RevenueTarget::where('year', $year)->where('month', '<=', $month)->sum('amount');

        $centres = RevenueCentre::active()->ordered()->get();
        $targets = RevenueTarget::where('year', $year)->where('month', $month)->selectRaw('revenue_centre_id, sum(amount) as total')->groupBy('revenue_centre_id')->pluck('total', 'revenue_centre_id');
        $returns = RevenueReturn::where('year', $year)->where('month', $month)->get()->keyBy('revenue_centre_id');
        $rows = $centres->map(function (RevenueCentre $c) use ($targets, $returns) {
            $r = $returns[$c->id] ?? null;
            $collected = $r && $r->status === ReturnStatus::Accepted ? (float) $r->total_collected : null;
            $target = (float) ($targets[$c->id] ?? 0);

            return [$c->name, RevenueReportService::money($target), $collected === null ? '—' : RevenueReportService::money($collected),
                $collected === null ? '—' : RevenueReportService::percent($collected, $target), $r ? $r->status->label() : 'Not received'];
        })->all();
        $received = $returns->filter(fn ($r) => $r->status === ReturnStatus::Accepted)->count();

        return [[
            ['label' => 'Collected in the month', 'value' => '₦'.RevenueReportService::money($monthCollected), 'sub' => 'Target ₦'.RevenueReportService::money($monthTarget).' · '.RevenueReportService::percent($monthCollected, $monthTarget).' achieved', 'tone' => $this->tone($monthCollected, $monthTarget)],
            ['label' => 'Collected this year to date', 'value' => '₦'.RevenueReportService::money($ytdCollected), 'sub' => 'Target ₦'.RevenueReportService::money($ytdTarget).' · '.RevenueReportService::percent($ytdCollected, $ytdTarget).' achieved', 'tone' => $this->tone($ytdCollected, $ytdTarget)],
            ['label' => 'Office returns accepted for the month', 'value' => $received.' of '.$centres->count(), 'sub' => 'From the area offices and headquarters', 'tone' => $received < $centres->count() ? 'warn' : 'good'],
        ], [
            'title' => 'Revenue by office for the month', 'rows' => $rows,
            'columns' => [['Office', 'left'], ['Target', 'right'], ['Collected', 'right'], ['Achieved', 'right'], ['Return', 'left']],
            'foot' => ['Total', RevenueReportService::money($monthTarget), RevenueReportService::money($monthCollected), RevenueReportService::percent($monthCollected, $monthTarget), ''],
            'note' => 'Collected is shown only for returns accepted by Revenue Accounting.',
        ]];
    }

    private function nonTax(int $year, int $month): array
    {
        $mdas = NtrMda::active()->with('returns')->orderBy('name')->get();
        $asOf = CarbonImmutable::today();
        $ytd = NtrReturn::where('year', $year)->where('month', '<=', $month)->where('status', NtrReturnStatus::Accepted->value);
        $collected = (float) (clone $ytd)->sum('collected');
        $remitted = (float) (clone $ytd)->sum('remitted');
        $behind = $mdas->filter(fn (NtrMda $m) => $m->outstandingPeriods($asOf) !== []);

        $rows = $mdas->map(function (NtrMda $m) use ($year, $month, $asOf) {
            $mine = $m->returns->filter(fn ($r) => $r->year === $year && $r->month <= $month && $r->status === NtrReturnStatus::Accepted);

            return [$m->name, RevenueReportService::money($mine->sum('collected')), RevenueReportService::money($mine->sum('remitted')),
                RevenueReportService::money($mine->sum('collected') - $mine->sum('remitted')), (string) count($m->outstandingPeriods($asOf))];
        })->all();

        return [[
            ['label' => 'Non-tax revenue paid in this year', 'value' => '₦'.RevenueReportService::money($remitted), 'sub' => 'Of ₦'.RevenueReportService::money($collected).' the MDAs collected', 'tone' => $remitted < $collected ? 'warn' : 'good'],
            ['label' => 'MDAs behind with their returns', 'value' => $behind->count().' of '.$mdas->count(), 'sub' => $behind->sum(fn ($m) => count($m->outstandingPeriods($asOf))).' returns outstanding', 'tone' => $behind->isNotEmpty() ? 'bad' : 'good'],
        ], $mdas->isEmpty() ? null : [
            'title' => 'Non-tax revenue by MDA, '.$year.' to the end of '.CarbonImmutable::create($year, $month, 1)->format('F'), 'rows' => $rows,
            'columns' => [['MDA', 'left'], ['Collected', 'right'], ['Paid in', 'right'], ['Not paid in', 'right'], ['Returns outstanding', 'right']],
            'foot' => ['Total', RevenueReportService::money($collected), RevenueReportService::money($remitted), RevenueReportService::money($collected - $remitted), (string) $behind->sum(fn ($m) => count($m->outstandingPeriods($asOf)))],
            'note' => 'Returns outstanding are counted to today.',
        ]];
    }

    private function plan(int $year): array
    {
        $plan = AnnualPlan::where('year', $year)->first();
        if (! $plan) {
            return [[['label' => 'Annual plan '.$year, 'value' => 'Not started', 'sub' => 'Planning, Research & Statistics prepares it', 'tone' => 'warn']], null];
        }
        $activities = $plan->activities()->with('directorate')->get();
        $done = $activities->where('status', ActivityStatus::Done)->count();
        $slipping = $activities->filter(fn ($a) => in_array($a->status, [ActivityStatus::AtRisk, ActivityStatus::Behind], true) || $a->setRelation('plan', $plan)->isLate())->count();
        $rows = $activities->groupBy('directorate_id')->map(fn ($list) => [
            $list->first()->directorate?->name ?? '—', (string) $list->count(), (string) $list->where('status', ActivityStatus::Done)->count(),
            (string) $list->filter(fn ($a) => in_array($a->status, [ActivityStatus::AtRisk, ActivityStatus::Behind], true))->count(),
            round($list->avg('progress')).'%',
        ])->sortBy(0)->values()->all();

        return [[
            ['label' => 'Annual plan '.$year, 'value' => $done.' of '.$activities->count().' done', 'sub' => $plan->status->label().' · '.round($activities->avg('progress') ?? 0).'% average progress', 'tone' => $plan->isApproved() ? 'neutral' : 'warn'],
            ['label' => 'Plan activities slipping', 'value' => (string) $slipping, 'sub' => 'At risk, behind, or past their quarter', 'tone' => $slipping ? 'bad' : 'good'],
        ], [
            'title' => 'Annual plan '.$year.' by unit ('.mb_strtolower($plan->status->label()).')', 'rows' => $rows,
            'columns' => [['Unit', 'left'], ['Activities', 'right'], ['Done', 'right'], ['At risk or behind', 'right'], ['Average progress', 'right']],
            'foot' => null, 'note' => null,
        ]];
    }

    /** @return array<int, array{label: string, value: int, note: string}> */
    private function officeWork(): array
    {
        return [
            ['label' => 'Documents held past the time allowed', 'value' => Document::overdue()->count(), 'note' => 'Memos, letters and vouchers in someone\'s inbox too long'],
            ['label' => 'Replies we owe, overdue', 'value' => ReplyTracker::owed()->overdue()->count(), 'note' => 'Letters to the EC\'s and EDs\' offices not yet answered'],
            ['label' => 'Meeting action points overdue', 'value' => MeetingAction::overdue()->count(), 'note' => ''],
            ['label' => 'Internal audit findings overdue', 'value' => InternalAuditFinding::overdue()->count(), 'note' => ''],
            ['label' => 'Purchase requests in progress', 'value' => PurchaseRequest::open()->count(), 'note' => ''],
            ['label' => 'Trips not yet retired', 'value' => TravelRequest::toRetire()->count(), 'note' => 'Back from the trip, report and retirement not sent'],
            ['label' => 'ICT help desk requests overdue', 'value' => IctTicket::overdue()->count(), 'note' => ''],
            ['label' => 'Security incidents open', 'value' => SecurityIncident::where('status', '!=', IncidentStatus::Closed->value)->count(), 'note' => ''],
            ['label' => 'Requests for data open', 'value' => DataRequest::whereNotIn('status', [DataRequestStatus::Sent->value, DataRequestStatus::Declined->value])->count(), 'note' => ''],
            ['label' => 'Staff in service', 'value' => StaffRecord::inService()->count(), 'note' => 'On the nominal roll'],
            ['label' => 'Staff on leave today', 'value' => LeaveRecord::granted()->onDate(today())->count(), 'note' => ''],
        ];
    }

    private function tone(float $actual, float $target): string
    {
        if ($target <= 0) {
            return 'neutral';
        }

        return $actual >= $target ? 'good' : ($actual >= 0.8 * $target ? 'warn' : 'bad');
    }
}
