<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Procurement\ProcurementReportService;
use App\Support\ProcurementAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Procurement reports, on screen or exported. Heads of department see their own requests and assets. */
class ProcurementReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, ProcurementReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        $all = ProcurementAccess::seesAll($user);
        abort_unless($all || ProcurementAccess::directorateIds($user) !== [], 403);
        $report ??= $all ? 'requests' : 'requests';
        abort_unless(isset(ProcurementReportService::REPORTS[$report]), 404);
        abort_if(! $all && ! in_array($report, ProcurementReportService::FOR_HEADS, true), 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'year' => ['nullable', 'integer', 'min:2020', 'max:2100'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $year = (int) ($filters['year'] ?? today()->year);
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'year' => $year, 'user' => $user]);
        $byYear = false;
        $subtitle = ($byYear ? 'Year '.$year : $from->format('j M Y').' to '.$to->format('j M Y')).' · '.($all ? 'All of KTIRS' : 'Your department');

        if ($export = $filters['export'] ?? null) {
            activity('procurement')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported procurement report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('procurement-'.$report, $result, $subtitle) : $this->reportPdf('procurement-'.$report, $result, $subtitle, $user);
        }

        return view('procurement.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'byYear' => $byYear,
            'reports' => collect(ProcurementReportService::REPORTS)->when(! $all, fn ($r) => $r->only(ProcurementReportService::FOR_HEADS))->all(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'year' => $year],
        ]);
    }
}
