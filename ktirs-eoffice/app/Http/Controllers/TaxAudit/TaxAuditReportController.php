<?php

namespace App\Http\Controllers\TaxAudit;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Services\TaxAudit\TaxAuditReportService;
use App\Support\TaxAuditAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Tax audit reports, on screen or exported to Excel (CSV) or PDF. Taxpayer data: for those who see all of Tax Audit. */
class TaxAuditReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, TaxAuditReportService $reports, string $report = 'cases'): View|Response
    {
        $user = $request->user();
        abort_unless(TaxAuditAccess::seesAll($user), 403);
        abort_unless(isset(TaxAuditReportService::REPORTS[$report]), 404);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'office' => ['nullable', 'integer', 'exists:revenue_centres,id'], 'export' => ['nullable', 'in:csv,pdf'],
        ]);
        $year = (int) ($filters['year'] ?? ($report === 'defaulters' ? now()->year - 1 : now()->year));
        $from = CarbonImmutable::parse($filters['from'] ?? now()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? now())->endOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }
        $f = ['year' => $year, 'from' => $from, 'to' => $to, 'office' => $filters['office'] ?? null];
        $result = $reports->build($report, $f);
        $office = $f['office'] ? RevenueCentre::find($f['office'])?->name : null;
        $subtitle = match ($report) {
            'enforcement' => $from->format('j M Y').' to '.$to->format('j M Y'),
            'ageing' => 'As at '.now()->format('j M Y'),
            'defaulters' => 'Employers\' returns for '.$year.'; debts as at '.now()->format('j M Y'),
            default => (string) $year,
        }.' · '.($office ?? 'All offices').' · amounts in naira';

        if ($export = $filters['export'] ?? null) {
            activity('tax_audit')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported tax audit report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('tax-audit-'.$report, $result, $subtitle) : $this->reportPdf('tax-audit-'.$report, $result, $subtitle, $user);
        }

        return view('tax-audit.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => TaxAuditReportService::REPORTS,
            'filters' => ['year' => $year, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'office' => $f['office']],
            'offices' => RevenueCentre::ordered()->get(['id', 'name']),
        ]);
    }
}
