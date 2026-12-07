<?php

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Legal\LegalReportService;
use App\Support\LegalAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Legal reports, on screen or exported to Excel (CSV) or PDF. Heads of department see the advice their department asked for. */
class LegalReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, LegalReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        $all = LegalAccess::seesAll($user);
        abort_unless($all || LegalAccess::seesUnitAdvice($user), 403);
        $report ??= $all ? 'diary' : 'advice';
        abort_if(! $all && ! in_array($report, LegalReportService::FOR_HEADS, true), 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        [$defaultFrom, $defaultTo] = $report === 'diary' ? [today(), today()->addDays(30)] : [today()->startOfYear(), today()];
        $from = CarbonImmutable::parse($filters['from'] ?? $defaultFrom)->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? $defaultTo)->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'user' => $user]);
        $asAt = in_array($report, ['agreements', 'recovery'], true);
        $subtitle = ($asAt ? 'As at '.today()->format('j M Y') : $from->format('j M Y').' to '.$to->format('j M Y')).' · '.($all ? 'All of KTIRS' : 'Your department or unit');

        if ($export = $filters['export'] ?? null) {
            activity('legal')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported legal report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('legal-'.$report, $result, $subtitle) : $this->reportPdf('legal-'.$report, $result, $subtitle, $user);
        }

        return view('legal.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'asAt' => $asAt,
            'reports' => collect(LegalReportService::REPORTS)->when(! $all, fn ($r) => $r->only(LegalReportService::FOR_HEADS))->all(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }
}
