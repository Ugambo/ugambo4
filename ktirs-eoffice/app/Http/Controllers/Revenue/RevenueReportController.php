<?php

namespace App\Http\Controllers\Revenue;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Services\Revenue\RevenueReportService;
use App\Support\RevenueAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Revenue reports, on screen or exported to Excel (CSV) or PDF, over the offices the person sees. */
class RevenueReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, RevenueReportService $reports, string $report = 'performance'): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeRevenue(), 403);
        abort_unless(isset(RevenueReportService::REPORTS[$report]), 404);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'from' => ['nullable', 'integer', 'min:1', 'max:12'], 'to' => ['nullable', 'integer', 'min:1', 'max:12'],
            'centre' => ['nullable', 'integer'], 'basis' => ['nullable', 'in:accepted,received'],
            'export' => ['nullable', 'in:csv,pdf'],
        ]);
        $ids = RevenueAccess::centreIds($user);
        $centre = ($filters['centre'] ?? null) && ($ids === null || in_array((int) $filters['centre'], $ids, true)) ? (int) $filters['centre'] : null;
        $period = RevenueReportService::period($filters['year'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null);
        $f = $period + ['centres' => $ids, 'centre' => $centre, 'basis' => $filters['basis'] ?? 'accepted'];
        $result = $reports->build($report, $f);

        $subtitle = ($report === 'trend' ? $period['year'] : ($report === 'status' ? RevenueReturn::monthLabel($period['year'], $period['to']) : RevenueReportService::periodLabel($period)))
            .' · '.($centre ? RevenueCentre::find($centre)->name : ($ids === null ? 'All offices' : 'Offices in your view'))
            .' · amounts in naira';

        if ($export = $filters['export'] ?? null) {
            activity('revenue')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported revenue report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('revenue-'.$report, $result, $subtitle) : $this->reportPdf('revenue-'.$report, $result, $subtitle, $user);
        }

        return view('revenue.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => RevenueReportService::REPORTS,
            'filters' => ['year' => $period['year'], 'from' => $period['from'], 'to' => $period['to'], 'centre' => $centre, 'basis' => $f['basis']],
            'centres' => RevenueAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(),
        ]);
    }
}
