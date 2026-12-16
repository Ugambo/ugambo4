<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\PlanningKpi;
use App\Services\Planning\KpiService;
use App\Support\PlanningAccess;
use App\Support\UserOptions;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The scorecard of key performance indicators, and the readings for each period. */
class KpiController extends Controller
{
    public function __construct(private KpiService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(PlanningAccess::seesKpis($user), 403);
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(PlanningKpi::CATEGORIES))], 'directorate' => ['nullable', 'integer'],
            'show' => ['nullable', 'in:active,inactive,all'], 'tone' => ['nullable', 'in:good,warn,bad,none'],
        ]);
        $show = $filters['show'] ?? 'active';
        $kpis = PlanningAccess::scopeKpis(PlanningKpi::query(), $user)->with('readings', 'directorate', 'reporter')
            ->when($show !== 'all', fn ($q) => $q->where('is_active', $show === 'active'))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['directorate'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->orderBy('category')->orderBy('code')->get()
            ->map(function (PlanningKpi $kpi) {
                $last = $kpi->readings->first();
                $achieved = $last ? $kpi->achievement((float) $last->actual, (float) $last->target) : null;

                return ['kpi' => $kpi, 'last' => $last, 'achieved' => $achieved, 'tone' => PlanningKpi::tone($achieved), 'missing' => $kpi->is_active ? $kpi->missingPeriods() : []];
            })
            ->when($filters['tone'] ?? null, fn ($c, $t) => $c->where('tone', $t))->values();
        $mine = collect(KpiService::outstanding($user))->filter(fn ($r) => PlanningAccess::canRecordReading($user, $r['kpi']) && ($r['kpi']->answerable()?->is($user) || PlanningAccess::isOfficer($user)));

        return view('planning.kpis.index', [
            'rows' => $kpis, 'filters' => ['show' => $show] + $filters, 'officer' => PlanningAccess::isOfficer($user), 'mine' => $mine->take(12), 'mineCount' => $mine->count(),
            'units' => Directorate::whereIn('id', PlanningKpi::whereNotNull('directorate_id')->distinct()->pluck('directorate_id'))->orderBy('name')->get(['id', 'name']),
            'counts' => $kpis->countBy('tone'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);

        return $this->form(new PlanningKpi(['measure' => 'percent', 'frequency' => 'quarterly', 'higher_is_better' => true, 'is_active' => true, 'starts_on' => today()->startOfYear()]));
    }

    public function edit(Request $request, PlanningKpi $kpi): View
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);

        return $this->form($kpi);
    }

    private function form(PlanningKpi $kpi): View
    {
        return view('planning.kpis.form', ['kpi' => $kpi, 'units' => Directorate::active()->orderBy('name')->get(['id', 'name']), 'userOptions' => UserOptions::active()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $kpi = $this->service->save(null, $this->validated($request), $request->user());

        return redirect()->route('planning.kpis.show', $kpi)->with('status', 'Indicator '.$kpi->code.' set up.');
    }

    public function update(Request $request, PlanningKpi $kpi): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $this->service->save($kpi, $this->validated($request), $request->user());

        return redirect()->route('planning.kpis.show', $kpi)->with('status', 'Indicator changed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(array_keys(PlanningKpi::CATEGORIES))], 'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'reporter_id' => ['nullable', 'integer', 'exists:users,id'], 'measure' => ['required', Rule::in(array_keys(PlanningKpi::MEASURES))],
            'baseline' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'target' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'higher_is_better' => ['required', 'boolean'], 'frequency' => ['required', Rule::in(array_keys(PlanningKpi::FREQUENCIES))],
            'starts_on' => ['required', 'date'], 'is_active' => ['nullable', 'boolean'],
        ], ['directorate_id.exists' => 'Choose a unit from the list.']);
    }

    public function show(Request $request, PlanningKpi $kpi): View
    {
        $user = $request->user();
        abort_unless(PlanningAccess::canSeeKpi($user, $kpi), 403);
        $kpi->load('readings.recorder', 'directorate', 'reporter');
        $periods = $kpi->endedPeriods(36);
        $have = $kpi->readings->keyBy('period');

        return view('planning.kpis.show', [
            'kpi' => $kpi, 'canRecord' => PlanningAccess::canRecordReading($user, $kpi), 'officer' => PlanningAccess::isOfficer($user),
            'periods' => $periods, 'have' => $have, 'missing' => $kpi->missingPeriods(),
            'chart' => $kpi->readings->take(12)->reverse()->values(),
            'answerable' => $kpi->answerable(), 'today' => CarbonImmutable::today(),
        ]);
    }

    public function record(Request $request, PlanningKpi $kpi): RedirectResponse
    {
        abort_unless(PlanningAccess::canRecordReading($request->user(), $kpi), 403);
        $data = $request->validate(['period' => ['required', 'string', 'max:10'], 'actual' => ['required', 'numeric', 'min:0', 'max:999999999999'], 'note' => ['nullable', 'string', 'max:1000']]);
        $reading = $this->service->record($kpi, $data['period'], (float) $data['actual'], $data['note'] ?? null, $request->user());

        return back()->with('status', 'Reading for '.$kpi->periodLabel($reading->period).' recorded.');
    }
}
