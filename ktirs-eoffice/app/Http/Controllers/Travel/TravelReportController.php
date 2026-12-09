<?php

namespace App\Http\Controllers\Travel;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Travel\TravelReportService;
use App\Support\TravelAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Travel reports on screen, Excel (CSV) or PDF. */
class TravelReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, TravelReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        abort_unless(self::allowed($user), 403);
        $report ??= 'register';
        abort_unless(array_key_exists($report, TravelReportService::REPORTS), 404);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today()->endOfMonth())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $reports->build($report, $user, $from->toDateString(), $to->toDateString());
        $scope = TravelAccess::seesAll($user) ? 'All directorates' : 'Your directorates';
        $subtitle = ($report === 'outstanding' ? 'As at '.today()->format('j M Y') : $from->format('j M Y').' to '.$to->format('j M Y')).' · '.$scope;

        if ($export = $filters['export'] ?? null) {
            activity('travel')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'ip' => $request->ip()])->log('Exported travel report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('travel-'.$report, $result, $subtitle) : $this->reportPdf('travel-'.$report, $result, $subtitle, $user);
        }

        return view('travel.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => TravelReportService::REPORTS,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public static function allowed($user): bool
    {
        return TravelAccess::seesAll($user) || TravelAccess::directorateIds($user) !== [];
    }
}
