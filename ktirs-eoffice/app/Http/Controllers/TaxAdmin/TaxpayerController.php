<?php

namespace App\Http\Controllers\TaxAdmin;

use App\Enums\TaxpayerType;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\Taxpayer;
use App\Services\TaxAdmin\AssessmentService;
use App\Support\TaxAdminAccess;
use App\Support\TaxpayerServiceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The taxpayer register (typed in until the tax management system is linked). */
class TaxpayerController extends Controller
{
    public function __construct(private AssessmentService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxpayers(), 403);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', Rule::enum(TaxpayerType::class)], 'office' => ['nullable', 'integer']]);
        $taxpayers = ($user->readsAllTaxpayers() ? Taxpayer::query() : TaxAdminAccess::scope(Taxpayer::query(), $user))->with('office')
            ->withSum(['assessments as owed' => fn ($q) => $q->standing()], 'amount')
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('tax-admin.taxpayers.index', [
            'taxpayers' => $taxpayers, 'filters' => $filters, 'types' => TaxpayerType::options(),
            'offices' => ($user->readsAllTaxpayers() ? RevenueCentre::query() : TaxAdminAccess::scope(RevenueCentre::query(), $user, 'id'))->ordered()->get(['id', 'name']),
            'canAdd' => TaxAdminAccess::workOffices($user)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $offices = TaxAdminAccess::workOffices($request->user());
        abort_if($offices->isEmpty(), 403);

        return view('tax-admin.taxpayers.form', ['taxpayer' => new Taxpayer(['type' => TaxpayerType::Individual, 'is_active' => true]), 'offices' => $offices, 'types' => TaxpayerType::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $taxpayer = $this->service->saveTaxpayer(null, $request->validate($this->rules()), $request->user());

        return redirect()->route('tax-admin.taxpayers.show', $taxpayer)->with('status', $taxpayer->name.' added.');
    }

    public function show(Request $request, Taxpayer $taxpayer): View
    {
        $user = $request->user();
        $inTaxAdmin = $user->canSeeTaxAdmin() && TaxAdminAccess::canSeeOffice($user, $taxpayer->revenue_centre_id);
        abort_unless($inTaxAdmin || $user->readsAllTaxpayers(), 403);
        if (! $inTaxAdmin) {
            activity('tax_admin')->causedBy($user)->performedOn($taxpayer)->event('taxpayer_viewed')->log('Tax Audit viewed taxpayer '.$taxpayer->name);
        }
        $taxpayer->load(['office', 'creator', 'tccApplications' => fn ($q) => $q->latest('id'), 'refunds' => fn ($q) => $q->latest('id')]);
        $assessments = $taxpayer->assessments()->with('taxHead')->withSum('collections as paid_total', 'amount')->latest('id')->get();
        $receipts = $taxpayer->collections()->with('taxHead')->latest('paid_on')->limit(50)->get();

        return view('tax-admin.taxpayers.show', [
            'taxpayer' => $taxpayer, 'assessments' => $assessments, 'receipts' => $receipts, 'canOpen' => $inTaxAdmin,
            'canWork' => TaxAdminAccess::canWorkAt($user, $taxpayer->revenue_centre_id),
            'owed' => $assessments->sum(fn ($a) => $a->balance()),
            'serviceCases' => $user->canSeeTaxpayerService() ? TaxpayerServiceAccess::scopeCases($taxpayer->serviceCases()->getQuery(), $user)->latest('id')->limit(20)->get() : collect(),
        ]);
    }

    public function edit(Request $request, Taxpayer $taxpayer): View
    {
        abort_unless(TaxAdminAccess::canWorkAt($request->user(), $taxpayer->revenue_centre_id), 403);

        return view('tax-admin.taxpayers.form', ['taxpayer' => $taxpayer, 'offices' => TaxAdminAccess::workOffices($request->user()), 'types' => TaxpayerType::options()]);
    }

    public function update(Request $request, Taxpayer $taxpayer): RedirectResponse
    {
        $this->service->saveTaxpayer($taxpayer, $request->validate($this->rules($taxpayer) + ['is_active' => ['nullable', 'boolean']]), $request->user());

        return redirect()->route('tax-admin.taxpayers.show', $taxpayer)->with('status', 'Taxpayer details saved.');
    }

    private function rules(?Taxpayer $taxpayer = null): array
    {
        return [
            'tin' => ['nullable', 'string', 'max:30', Rule::unique('taxpayers', 'tin')->ignore($taxpayer?->id)], 'name' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::enum(TaxpayerType::class)], 'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'], 'rc_number' => ['nullable', 'string', 'max:30'], 'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
