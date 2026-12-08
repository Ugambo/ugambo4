<?php

namespace App\Http\Controllers\RoadTax;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\Setting;
use App\Services\RoadTax\RoadTaxReportService;
use App\Support\RoadTaxAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Road taxes reports, on screen or exported to Excel (CSV) or PDF, for the offices the reader may see. */
class RoadTaxReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, RoadTaxReportService $reports, string $report = 'collections'): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeRoadTaxes(), 403);
        abort_unless(isset(RoadTaxReportService::REPORTS[$report]), 404);
        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'office' => ['nullable', 'integer', 'exists:revenue_centres,id'], 'export' => ['nullable', 'in:csv,pdf'],
        ]);
        $defaultFrom = $report === 'expiring' ? today() : today()->startOfMonth();
        $defaultTo = $report === 'expiring' ? today()->addDays((int) Setting::get('roadtax_expiry_notice_days', 30)) : today();
        $from = CarbonImmutable::parse($filters['from'] ?? $defaultFrom)->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? $defaultTo)->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $ids = RoadTaxAccess::officeIds($user);
        if ($office = $filters['office'] ?? null) {
            abort_unless(RoadTaxAccess::canSeeOffice($user, (int) $office), 403);
            $ids = [(int) $office];
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'ids' => $ids]);
        $subtitle = ($report === 'plates' ? 'Stock as at '.today()->format('j M Y').'; issued ' : '').$from->format('j M Y').' to '.$to->format('j M Y')
            .' · '.($office ? RevenueCentre::find($office)?->name : ($ids === null ? 'All offices' : 'Your offices')).' · amounts in naira';

        if ($export = $filters['export'] ?? null) {
            activity('road_taxes')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported road taxes report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('road-taxes-'.$report, $result, $subtitle) : $this->reportPdf('road-taxes-'.$report, $result, $subtitle, $user);
        }

        return view('road-taxes.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => RoadTaxReportService::REPORTS,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'office' => $filters['office'] ?? null],
            'offices' => RoadTaxAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
        ]);
    }
}
