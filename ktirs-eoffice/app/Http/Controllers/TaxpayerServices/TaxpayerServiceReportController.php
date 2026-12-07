<?php

namespace App\Http\Controllers\TaxpayerServices;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Services\TaxpayerServices\TaxpayerServiceReportService;
use App\Support\TaxpayerServiceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Taxpayer Service reports, on screen or exported to Excel (CSV) or PDF, for the offices the reader may see. */
class TaxpayerServiceReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, TaxpayerServiceReportService $reports, string $report = 'cases'): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxpayerService(), 403);
        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'office' => ['nullable', 'string', 'max:10'], 'export' => ['nullable', 'in:csv,pdf'],
        ]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $ids = TaxpayerServiceAccess::officeIds($user);
        $office = $filters['office'] ?? null;
        if ($office === 'hq') {
            abort_unless($ids === null, 403);
        } elseif ($office !== null) {
            $office = (int) $office;
            abort_unless(TaxpayerServiceAccess::canSeeOffice($user, $office), 403);
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'ids' => $ids, 'office' => $office]);
        $where = match (true) {
            $office === 'hq' => 'Taxpayer Service (HQ)', $office !== null => RevenueCentre::find($office)?->name, default => $ids === null ? 'All offices' : 'Your offices',
        };
        $subtitle = $from->format('j M Y').' to '.$to->format('j M Y').' · '.$where;

        if ($export = $filters['export'] ?? null) {
            activity('taxpayer_service')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported taxpayer service report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('taxpayer-service-'.$report, $result, $subtitle) : $this->reportPdf('taxpayer-service-'.$report, $result, $subtitle, $user);
        }

        return view('taxpayer-service.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => TaxpayerServiceReportService::REPORTS,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'office' => $filters['office'] ?? null],
            'offices' => TaxpayerServiceAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']), 'seesHq' => $ids === null,
        ]);
    }
}
