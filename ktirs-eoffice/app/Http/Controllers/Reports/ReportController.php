<?php

namespace App\Http\Controllers\Reports;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Services\Reports\ReportService;
use App\Support\CsvReader;
use App\Support\ReportScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Management reports for the EC, EDs, Directors, office P.A.s and auditors, each limited to their part of the organisation. */
class ReportController extends Controller
{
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

            return $export === 'csv' ? $this->csv($report, $result, $subtitle) : $this->pdf($report, $result, $subtitle, $user);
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

    private function csv(string $key, array $result, string $subtitle): Response
    {
        return response()->streamDownload(function () use ($result, $subtitle) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$result['title']]);
            fputcsv($out, [$subtitle]);
            foreach ($result['tables'] as $table) {
                fputcsv($out, []);
                fputcsv($out, [$table['title']]);
                fputcsv($out, array_map(fn ($c) => $c[0], $table['columns']));
                foreach ($table['rows'] as $row) {
                    fputcsv($out, array_map(fn ($cell) => CsvReader::safe(is_array($cell) ? $cell['text'] : $cell), $row));
                }
                if (! empty($table['foot'])) {
                    fputcsv($out, array_map(fn ($cell) => CsvReader::safe($cell), $table['foot']));
                }
            }
            fclose($out);
        }, "report-{$key}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function pdf(string $key, array $result, string $subtitle, $user): Response
    {
        return Pdf::loadView('pdf.report', [
            'result' => $result,
            'subtitle' => $subtitle,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
            'printedBy' => $user,
        ])->setPaper('a4', 'landscape')->setOption(['isRemoteEnabled' => false])
            ->download("report-{$key}-".now()->format('Y-m-d').'.pdf');
    }
}
