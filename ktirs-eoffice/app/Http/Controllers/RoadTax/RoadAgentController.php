<?php

namespace App\Http\Controllers\RoadTax;

use App\Enums\CommissionStatus;
use App\Http\Controllers\Controller;
use App\Models\AgentCommission;
use App\Models\RevenueCentre;
use App\Models\RoadAgent;
use App\Models\RoadPaper;
use App\Services\RoadTax\CollectionService;
use App\Support\RoadTaxAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Collection agents, what they collected and their monthly commission (approved here, paid by Finance & Accounts). */
class RoadAgentController extends Controller
{
    public function __construct(private CollectionService $collections) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRoadTaxes() || $user->canManageFinance(), 403);
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? today()->format('Y-m');
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $ids = $user->canManageFinance() ? null : RoadTaxAccess::officeIds($user);
        $agents = RoadAgent::with('office')->when($ids !== null, fn ($q) => $q->whereIn('revenue_centre_id', $ids ?: [0]))->orderBy('code')->get();
        $collected = RoadPaper::standing()->whereIn('road_agent_id', $agents->pluck('id'))
            ->whereBetween('issued_on', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->selectRaw('road_agent_id, count(*) as papers, sum(amount) as total')->groupBy('road_agent_id')->get()->keyBy('road_agent_id');

        return view('road-taxes.agents.index', [
            'agents' => $agents, 'collected' => $collected, 'month' => $month, 'monthLabel' => $start->format('F Y'),
            'statements' => AgentCommission::with('agent')->whereIn('road_agent_id', $agents->pluck('id'))->where('month', $month)->get()->keyBy('road_agent_id'),
            'toPay' => AgentCommission::with('agent')->whereIn('road_agent_id', $agents->pluck('id'))->where('status', CommissionStatus::Approved->value)->orderBy('month')->get(),
            'isManager' => RoadTaxAccess::isManager($user), 'canPay' => $user->canManageFinance(),
            'offices' => RevenueCentre::active()->ordered()->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        $agent = RoadAgent::create($this->validated($request) + ['is_active' => true]);
        activity('road_taxes')->causedBy($request->user())->performedOn($agent)->event('agent_added')->log('Added agent '.$agent->label());

        return back()->with('status', 'Agent '.$agent->label().' added.');
    }

    public function show(Request $request, RoadAgent $agent): View
    {
        $user = $request->user();
        abort_unless($user->canManageFinance() || ($user->canSeeRoadTaxes() && RoadTaxAccess::canSeeOffice($user, $agent->revenue_centre_id)), 403);
        $agent->load('office');

        return view('road-taxes.agents.show', [
            'agent' => $agent,
            'statements' => $agent->commissions()->with('approver', 'payer')->orderByDesc('month')->get(),
            'papers' => $agent->papers()->standing()->with('vehicle')->orderByDesc('issued_on')->latest('id')->limit(50)->get(),
            'isManager' => RoadTaxAccess::isManager($user), 'canPay' => $user->canManageFinance(),
            'offices' => RevenueCentre::active()->ordered()->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, RoadAgent $agent): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        $agent->update($this->validated($request, $agent) + ['is_active' => $request->boolean('is_active')]);
        activity('road_taxes')->causedBy($request->user())->performedOn($agent)->event('agent_updated')->log('Updated agent '.$agent->label());

        return back()->with('status', 'Agent updated.');
    }

    public function generate(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $count = $this->collections->generateCommission($data['month'], $request->user());

        return redirect()->route('road-taxes.agents.index', ['month' => $data['month']])->with('status', $count.' commission statement(s) worked out.');
    }

    public function approve(Request $request, AgentCommission $statement): RedirectResponse
    {
        $this->collections->approveCommission($statement, $request->user());

        return back()->with('status', 'Commission approved and sent to Finance & Accounts to pay.');
    }

    public function paid(Request $request, AgentCommission $statement): RedirectResponse
    {
        $data = $request->validate(['paid_on' => ['required', 'date'], 'payment_reference' => ['required', 'string', 'max:100']],
            ['payment_reference.required' => 'Give the payment voucher or transfer reference.']);
        $this->collections->markCommissionPaid($statement, $data, $request->user());

        return back()->with('status', 'Commission recorded as paid.');
    }

    private function validated(Request $request, ?RoadAgent $agent = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/]+$/', Rule::unique('road_agents', 'code')->ignore($agent)],
            'name' => ['required', 'string', 'max:200'], 'phone' => ['nullable', 'string', 'max:30'],
            'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'], 'commission_rate' => ['required', 'numeric', 'min:0', 'max:50'],
        ]);
    }
}
