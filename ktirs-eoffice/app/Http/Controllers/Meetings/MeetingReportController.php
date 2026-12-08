<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Meetings\MeetingReportService;
use App\Support\MeetingAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Meeting reports for chairs and secretaries (their committees) and the EC (all), on screen, Excel (CSV) or PDF. */
class MeetingReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, MeetingReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        abort_unless(MeetingAccess::runsAny($user), 403);
        $report ??= 'committees';
        abort_unless(array_key_exists($report, MeetingReportService::REPORTS), 404);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'user' => $user]);
        $asAt = $report === 'open';
        $subtitle = ($asAt ? 'As at '.today()->format('j M Y') : $from->format('j M Y').' to '.$to->format('j M Y')).' · '.(MeetingAccess::seesAll($user) ? 'All committees' : 'Committees you run');

        if ($export = $filters['export'] ?? null) {
            activity('meetings')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'ip' => $request->ip()])->log('Exported meetings report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('meetings-'.$report, $result, $subtitle) : $this->reportPdf('meetings-'.$report, $result, $subtitle, $user);
        }

        return view('meetings.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'asAt' => $asAt, 'reports' => MeetingReportService::REPORTS,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }
}
