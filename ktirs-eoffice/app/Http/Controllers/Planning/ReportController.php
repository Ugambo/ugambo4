<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\NonTaxRevenue\NtrReportService;
use App\Services\Planning\PlanningReportService;
use App\Support\NtrAccess;
use App\Support\PlanningAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Non-Tax Revenue's and Planning's reports, on screen or exported. */
class ReportController extends Controller
{
    use ExportsReports;

    public function ntr(Request $request, NtrReportService $reports, ?string $report = null): View|Response
    {
        abort_unless(NtrAccess::seesAll($request->user()), 403);

        return $this->show($request, $report ?? 'remittances', NtrReportService::REPORTS, fn ($r, $f) => $reports->build($r, $f), 'ntr', 'non_tax_revenue', 'All MDAs');
    }

    public function planning(Request $request, PlanningReportService $reports, ?string $report = null): View|Response
    {
        abort_unless(PlanningAccess::seesAll($request->user()), 403);

        return $this->show($request, $report ?? 'plan', PlanningReportService::REPORTS, fn ($r, $f) => $reports->build($r, $f), 'planning', 'planning', 'The whole Service');
    }

    private function show(Request $request, string $report, array $list, callable $build, string $unit, string $channel, string $scope): View|Response
    {
        abort_unless(isset($list[$report]), 404);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString()]);
        $subtitle = $from->format('j M Y').' to '.$to->format('j M Y').' · '.$scope;

        if ($export = $filters['export'] ?? null) {
            activity($channel)->causedBy($request->user())->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'ip' => $request->ip()])->log('Exported report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv($unit.'-'.$report, $result, $subtitle) : $this->reportPdf($unit.'-'.$report, $result, $subtitle, $request->user());
        }

        return view($unit.'.reports', ['key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => $list,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()]]);
    }
}
