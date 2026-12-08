<?php

namespace App\Http\Controllers\Correspondence;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Correspondence\ReplyReportService;
use App\Support\CorrespondenceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Correspondence reports for the offices (their own) and the EC (all), on screen, Excel (CSV) or PDF. */
class ReplyReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, ReplyReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        abort_unless(CorrespondenceAccess::runsAny($user), 403);
        $report ??= 'offices';
        abort_unless(array_key_exists($report, ReplyReportService::REPORTS), 404);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'user' => $user]);
        $asAt = $report === 'open';
        $subtitle = ($asAt ? 'As at '.today()->format('j M Y') : $from->format('j M Y').' to '.$to->format('j M Y')).' · '.(CorrespondenceAccess::seesAll($user) ? 'All offices' : 'Your office');

        if ($export = $filters['export'] ?? null) {
            activity('correspondence')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'ip' => $request->ip()])->log('Exported correspondence report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('correspondence-'.$report, $result, $subtitle) : $this->reportPdf('correspondence-'.$report, $result, $subtitle, $user);
        }

        return view('correspondence.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'asAt' => $asAt, 'reports' => ReplyReportService::REPORTS,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }
}
