<?php

namespace App\Http\Controllers\Ict;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Ict\IctReportService;
use App\Support\IctAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** ICT reports, on screen or exported to Excel (CSV) or PDF. Heads of department see their own department's. */
class IctReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, IctReportService $reports, string $report = 'helpdesk'): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeIctRegister(), 403);
        $all = IctAccess::seesAll($user);
        abort_if(in_array($report, ['licences', 'technicians'], true) && ! $all, 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'user' => $user]);
        $subtitle = ($report === 'assets' ? 'As at '.today()->format('j M Y') : $from->format('j M Y').' to '.$to->format('j M Y')).' · '.($all ? 'All of KTIRS' : 'Your department or unit');

        if ($export = $filters['export'] ?? null) {
            activity('ict')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported ICT report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('ict-'.$report, $result, $subtitle) : $this->reportPdf('ict-'.$report, $result, $subtitle, $user);
        }

        return view('ict.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle,
            'reports' => collect(IctReportService::REPORTS)->when(! $all, fn ($r) => $r->except(['licences', 'technicians']))->all(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }
}
