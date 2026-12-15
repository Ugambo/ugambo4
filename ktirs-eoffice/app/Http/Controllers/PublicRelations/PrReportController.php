<?php

namespace App\Http\Controllers\PublicRelations;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\PublicRelations\PrReportService;
use App\Services\Security\SecurityReportService;
use App\Support\PrAccess;
use App\Support\SecurityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Public Relations and Security reports, on screen or exported. Each unit's reports are for those who see all its work. */
class PrReportController extends Controller
{
    use ExportsReports;

    public function pr(Request $request, PrReportService $reports, ?string $report = null): View|Response
    {
        abort_unless(PrAccess::seesAll($request->user()), 403);

        return $this->show($request, $report ?? 'releases', PrReportService::REPORTS, fn ($r, $f) => $reports->build($r, $f), 'pr', 'public_relations', 'All of Public Relations');
    }

    public function security(Request $request, SecurityReportService $reports, ?string $report = null): View|Response
    {
        abort_unless(SecurityAccess::seesAll($request->user()), 403);

        return $this->show($request, $report ?? 'incidents', SecurityReportService::REPORTS, fn ($r, $f) => $reports->build($r, $f), 'security', 'security', 'All of Security');
    }

    private function show(Request $request, string $report, array $list, callable $build, string $unit, string $channel, string $scope): View|Response
    {
        abort_unless(isset($list[$report]), 404);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $result = $build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString()]);
        $subtitle = $from->format('j M Y').' to '.$to->format('j M Y').' · '.$scope;

        if ($export = $filters['export'] ?? null) {
            activity($channel)->causedBy($request->user())->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'ip' => $request->ip()])->log('Exported report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv($unit.'-'.$report, $result, $subtitle) : $this->reportPdf($unit.'-'.$report, $result, $subtitle, $request->user());
        }

        return view($unit.'.reports', ['key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => $list,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()]]);
    }
}
