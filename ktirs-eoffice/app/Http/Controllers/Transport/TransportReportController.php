<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Transport\TransportReportService;
use App\Support\TransportAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Transport reports, on screen or exported to Excel (CSV) or PDF. Heads of department see their own trips. */
class TransportReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, TransportReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        abort_unless(TransportAccess::seesUnitTrips($user), 403);
        $all = TransportAccess::seesAll($user);
        $report ??= $all ? 'fleet' : 'trips';
        abort_if(! $all && ! in_array($report, TransportReportService::FOR_HEADS, true), 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'user' => $user]);
        $subtitle = ($report === 'fleet' ? 'As at '.today()->format('j M Y') : $from->format('j M Y').' to '.$to->format('j M Y')).' · '.($all ? 'All of KTIRS' : 'Your department or unit');

        if ($export = $filters['export'] ?? null) {
            activity('transport')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported transport report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('transport-'.$report, $result, $subtitle) : $this->reportPdf('transport-'.$report, $result, $subtitle, $user);
        }

        return view('transport.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle,
            'reports' => collect(TransportReportService::REPORTS)->when(! $all, fn ($r) => $r->only(TransportReportService::FOR_HEADS))->all(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }
}
