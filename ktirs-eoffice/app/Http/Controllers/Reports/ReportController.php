<?php

namespace App\Http\Controllers\Reports;

use App\Enums\DocumentType;
use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use App\Support\ReportScope;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Management reports for the EC, EDs, Directors, office P.A.s and auditors, each limited to their part of the organisation. */
class ReportController extends Controller
{
    use ExportsReports;

    public function __construct(private ReportService $reports) {}

    public function index(Request $request): View
    {
        $scope = ReportScope::for($request->user());
        abort_unless($scope, 403);

        return view('reports.index', ['reports' => ReportService::REPORTS, 'scope' => $scope]);
    }

    public function show(Request $request, string $report): View|Response
    {
        abort_unless(array_key_exists($report, ReportService::REPORTS), 404);
        $user = $request->user();
        $scope = ReportScope::for($user);
        abort_unless($scope, 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'directorate' => ['nullable', 'string', 'max:10'],
            'type' => ['nullable', Rule::in(array_map(fn ($t) => $t->value, DocumentType::cases()))],
            'export' => ['nullable', 'in:csv,pdf'],
        ]);
        [$from, $to] = ReportService::period($filters['from'] ?? null, $filters['to'] ?? null);
        if ($from->diffInDays($to) > 731) {
            $from = $to->copy()->subDays(731)->startOfDay();
        }
        $narrowed = $scope->only($filters['directorate'] ?? null);
        $result = $this->reports->build($report, $narrowed, ['from' => $from, 'to' => $to, 'type' => $filters['type'] ?? null], $user);

        $subtitle = collect([
            $report === 'overdue' ? 'Position on '.now()->format('j M Y') : ReportService::periodLabel($from, $to),
            $narrowed->label(),
            ($filters['type'] ?? null) ? DocumentType::from($filters['type'])->label().' only' : null,
        ])->filter()->join(' · ');

        if ($export = $filters['export'] ?? null) {
            activity('reports')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter($filters), 'ip' => $request->ip()])
                ->log('Exported report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('report-'.$report, $result, $subtitle) : $this->reportPdf('report-'.$report, $result, $subtitle, $user);
        }

        return view('reports.show', [
            'key' => $report,
            'result' => $result,
            'subtitle' => $subtitle,
            'filters' => $filters + ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'directorates' => $scope->options(),
            'coversAll' => $scope->all,
            'types' => DocumentType::options(),
            'reports' => ReportService::REPORTS,
        ]);
    }
}
