<?php

namespace App\Http\Controllers\TaxAdmin;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Services\TaxAdmin\TaxAdminReportService;
use App\Support\TaxAdminAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Tax administration reports, on screen or exported to Excel (CSV) or PDF, for the offices the reader may see. */
class TaxAdminReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, TaxAdminReportService $reports, string $report = 'assessments'): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAdmin(), 403);
        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'office' => ['nullable', 'integer', 'exists:revenue_centres,id'], 'export' => ['nullable', 'in:csv,pdf'],
        ]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $ids = TaxAdminAccess::officeIds($user);
        if ($office = $filters['office'] ?? null) {
            abort_unless(TaxAdminAccess::canSeeOffice($user, (int) $office), 403);
            $ids = [(int) $office];
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'ids' => $ids]);
        $subtitle = $from->format('j M Y').' to '.$to->format('j M Y').' · '.($office ? RevenueCentre::find($office)?->name : ($ids === null ? 'All offices' : 'Your offices')).' · amounts in naira';

        if ($export = $filters['export'] ?? null) {
            activity('tax_admin')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported tax administration report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('tax-admin-'.$report, $result, $subtitle) : $this->reportPdf('tax-admin-'.$report, $result, $subtitle, $user);
        }

        return view('tax-admin.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => TaxAdminReportService::REPORTS,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'office' => $filters['office'] ?? null],
            'offices' => TaxAdminAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
        ]);
    }
}
