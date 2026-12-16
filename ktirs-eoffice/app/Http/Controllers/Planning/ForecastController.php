<?php

namespace App\Http\Controllers\Planning;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Models\RevenueForecast;
use App\Models\RevenueReturn;
use App\Models\User;
use App\Services\Planning\ForecastService;
use App\Support\PlanningAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Revenue forecasts for a year, and how collections compare with them. */
class ForecastController extends Controller
{
    public function __construct(private ForecastService $service) {}

    private function canSee(User $user, ?RevenueForecast $forecast = null): bool
    {
        return PlanningAccess::seesForecasts($user) || PlanningAccess::forecastApprover($forecast?->preparer)?->is($user);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($this->canSee($user), 403);
        $forecasts = RevenueForecast::with('preparer', 'lines')->orderByDesc('year')->latest('id')->paginate(25);

        return view('planning.forecasts.index', ['forecasts' => $forecasts, 'officer' => PlanningAccess::isOfficer($user), 'nextYear' => now()->year + 1]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:'.(now()->year + 5)], 'title' => ['required', 'string', 'max:200'],
            'method' => ['required', Rule::in(array_keys(RevenueForecast::METHODS))], 'assumptions' => ['required', 'string', 'max:5000'],
            'growth' => ['nullable', 'numeric', 'min:-90', 'max:500'],
        ]);
        $forecast = $this->service->create($data, $request->user());

        return redirect()->route('planning.forecasts.show', $forecast)->with('status', 'Started as '.$forecast->number.'. Check the figures, then send it for approval.');
    }

    public function show(Request $request, RevenueForecast $forecast): View
    {
        $user = $request->user();
        abort_unless($this->canSee($user, $forecast), 403);
        $forecast->load('lines.taxHead', 'events.user', 'preparer', 'decider');
        $months = (int) RevenueReturn::where('year', $forecast->year)->where('status', ReturnStatus::Accepted->value)->max('month');
        $actual = $months ? RevenueForecast::collected($forecast->year) : collect();
        $approver = PlanningAccess::forecastApprover($forecast->preparer);

        return view('planning.forecasts.show', [
            'forecast' => $forecast, 'totals' => $forecast->totals(), 'actual' => $actual, 'months' => $months,
            'officer' => PlanningAccess::isOfficer($user), 'approver' => $approver, 'isApprover' => $approver?->is($user) ?? false,
        ]);
    }

    public function update(Request $request, RevenueForecast $forecast): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'method' => ['required', Rule::in(array_keys(RevenueForecast::METHODS))],
            'assumptions' => ['required', 'string', 'max:5000'], 'lines' => ['array'],
            'lines.*.low' => ['required', 'numeric', 'min:0', 'max:999999999999'], 'lines.*.expected' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.high' => ['required', 'numeric', 'min:0', 'max:999999999999'], 'lines.*.note' => ['nullable', 'string', 'max:300'],
        ]);
        $this->service->update($forecast, $data, $request->user());

        return back()->with('status', 'Saved.');
    }

    public function submit(Request $request, RevenueForecast $forecast): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $this->service->submit($forecast, $request->user());

        return back()->with('status', 'Sent for approval.');
    }

    public function decide(Request $request, RevenueForecast $forecast): RedirectResponse
    {
        abort_unless(PlanningAccess::forecastApprover($forecast->preparer)?->is($request->user()), 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->decide($forecast, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved.' : 'Returned for changes.');
    }

    public function comment(Request $request, RevenueForecast $forecast): RedirectResponse
    {
        abort_unless($this->canSee($request->user(), $forecast), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $this->service->comment($forecast, $data['body'], null, $request->user());

        return back()->with('status', 'Message added.');
    }
}
