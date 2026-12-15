<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Planning\FiguresService;
use App\Support\PlanningAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** One page of figures for the Executive Chairman, for a month; also as Excel (CSV) or PDF. */
class FiguresController extends Controller
{
    use ExportsReports;

    public function __invoke(Request $request, FiguresService $figures): View|Response
    {
        abort_unless(PlanningAccess::seesFigures($request->user()), 403);
        $f = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'export' => ['nullable', 'in:csv,pdf']]);
        $default = today()->day <= 15 ? today()->subMonthNoOverflow() : today();
        [$year, $month] = isset($f['month']) ? array_map('intval', explode('-', $f['month'])) : [$default->year, $default->month];
        $result = $figures->build($year, $month);
        $subtitle = 'As at '.now()->format('j M Y, H:i');

        if ($export = $f['export'] ?? null) {
            activity('planning')->causedBy($request->user())->event('export')->withProperties(['report' => 'figures', 'format' => $export, 'ip' => $request->ip()])->log('Exported '.$result['title']);
            $result['tables'] = array_merge([[
                'title' => 'Headline figures', 'rows' => array_map(fn ($t) => [$t['label'], $t['value'], $t['sub']], $result['tiles']),
                'columns' => [['', 'left'], ['', 'right'], ['', 'left']], 'foot' => null, 'note' => null,
            ]], $result['tables']);

            return $export === 'csv' ? $this->reportCsv('figures-'.sprintf('%04d-%02d', $year, $month), $result, $subtitle)
                : $this->reportPdf('figures-'.sprintf('%04d-%02d', $year, $month), $result, $subtitle, $request->user());
        }

        return view('planning.figures', ['result' => $result, 'subtitle' => $subtitle, 'month' => sprintf('%04d-%02d', $year, $month)]);
    }
}
