<?php

namespace App\Http\Controllers\Diary;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Diary\DiaryReportService;
use App\Support\DiaryAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Diary reports for an office (the EC: every office), on screen, Excel (CSV) or PDF. */
class DiaryReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, DiaryReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        $offices = DiaryAccess::viewableOffices($user);
        abort_if($offices->isEmpty(), 403);
        $report ??= 'visitors';
        abort_unless(array_key_exists($report, DiaryReportService::REPORTS), 404);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfMonth())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $reports->build($report, $offices, $from->toDateString(), $to->toDateString());
        $subtitle = $from->format('j M Y').' to '.$to->format('j M Y').' · '.($offices->count() > 1 ? 'All offices' : 'Your office');

        if ($export = $filters['export'] ?? null) {
            activity('diary')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'ip' => $request->ip()])->log('Exported diary report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('diary-'.$report, $result, $subtitle) : $this->reportPdf('diary-'.$report, $result, $subtitle, $user);
        }

        return view('diary.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => DiaryReportService::REPORTS,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }
}
