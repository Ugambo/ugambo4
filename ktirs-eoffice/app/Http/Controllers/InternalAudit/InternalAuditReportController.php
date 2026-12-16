<?php

namespace App\Http\Controllers\InternalAudit;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\InternalAudit\InternalAuditReportService;
use App\Support\InternalAuditAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Internal audit reports, on screen or exported. Heads of department see their own units' queries and findings. */
class InternalAuditReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, InternalAuditReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        $all = InternalAuditAccess::seesAll($user);
        abort_unless($all || InternalAuditAccess::unitIds($user) !== [], 403);
        $report ??= $all ? 'coverage' : 'findings';
        abort_unless(isset(InternalAuditReportService::REPORTS[$report]), 404);
        abort_if(! $all && ! in_array($report, InternalAuditReportService::FOR_HEADS, true), 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'year' => ['nullable', 'integer', 'min:2020', 'max:2100'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $year = (int) ($filters['year'] ?? today()->year);
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'year' => $year, 'user' => $user]);
        $byYear = $report === 'coverage';
        $snapshot = $report === 'risks';
        $subtitle = ($snapshot ? 'As at '.today()->format('j M Y') : ($byYear ? 'Year '.$year : $from->format('j M Y').' to '.$to->format('j M Y'))).' · '.($all ? 'All of KTIRS' : 'Your department or unit');

        if ($export = $filters['export'] ?? null) {
            activity('internal_audit')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported internal audit report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('internal-audit-'.$report, $result, $subtitle) : $this->reportPdf('internal-audit-'.$report, $result, $subtitle, $user);
        }

        return view('internal-audit.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'byYear' => $byYear, 'snapshot' => $snapshot,
            'reports' => collect(InternalAuditReportService::REPORTS)->when(! $all, fn ($r) => $r->only(InternalAuditReportService::FOR_HEADS))->all(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'year' => $year],
        ]);
    }
}
