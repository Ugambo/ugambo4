<?php

namespace App\Http\Controllers\RoadTax;

use App\Enums\RoadPaperKind;
use App\Enums\VehicleStatus;
use App\Enums\VehicleType;
use App\Http\Controllers\Controller;
use App\Models\Plate;
use App\Models\RevenueCentre;
use App\Models\RoadAgent;
use App\Models\RoadListItem;
use App\Models\RoadPaper;
use App\Models\Setting;
use App\Models\Vehicle;
use App\Services\RoadTax\RoadTaxService;
use App\Support\RoadTaxAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The vehicle register: search, registration, a vehicle's papers, renewals and change of ownership. */
class VehicleController extends Controller
{
    public function __construct(private RoadTaxService $roadTax) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRoadTaxes(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', Rule::in(RoadListItem::codes(RoadListItem::VEHICLE_TYPE))], 'office' => ['nullable', 'integer'],
            'licence' => ['nullable', 'in:valid,expiring,expired,none'],
        ]);
        $today = today()->toDateString();
        $soon = today()->addDays((int) Setting::get('roadtax_expiry_notice_days', 30))->toDateString();
        $latestLicence = RoadPaper::selectRaw('max(expires_on)')->whereColumn('vehicle_id', 'vehicles.id')->where('kind', RoadPaperKind::VehicleLicence->value)->whereNull('cancelled_at');
        $vehicles = RoadTaxAccess::scope(Vehicle::query(), $user)->with('office')->addSelect(['vehicles.*', 'licence_expires' => $latestLicence])
            ->when($filters['q'] ?? null, function ($q, $t) {
                $plate = RoadTaxService::formatPlate($t);
                $q->where(fn ($w) => $w->where('plate_number', 'like', "%{$plate}%")->orWhere('owner_name', 'like', "%{$t}%")->orWhere('chassis_number', 'like', "%{$t}%")->orWhere('owner_phone', 'like', "%{$t}%"));
            })
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('vehicle_type', $t))
            ->when($filters['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->when(($filters['licence'] ?? null) === 'none', fn ($q) => $q->whereDoesntHave('papers', fn ($p) => $p->where('kind', RoadPaperKind::VehicleLicence->value)->whereNull('cancelled_at')))
            ->when(($filters['licence'] ?? null) === 'expired', fn ($q) => $q->where($latestLicence, '<', $today))
            ->when(($filters['licence'] ?? null) === 'expiring', fn ($q) => $q->where($latestLicence, '>=', $today)->where($latestLicence, '<=', $soon))
            ->when(($filters['licence'] ?? null) === 'valid', fn ($q) => $q->where($latestLicence, '>', $soon))
            ->latest('id')->paginate(25)->withQueryString();

        return view('road-taxes.vehicles.index', [
            'vehicles' => $vehicles, 'filters' => $filters, 'types' => RoadListItem::entries(RoadListItem::VEHICLE_TYPE)->map->label()->all(),
            'offices' => RoadTaxAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
            'canRecord' => RoadTaxAccess::workOffices($user)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $offices = RoadTaxAccess::workOffices($user);
        abort_if($offices->isEmpty(), 403);
        $officeIds = $offices->pluck('id')->all();
        $plates = Plate::inStock()->where(fn ($q) => $q->whereIn('revenue_centre_id', $officeIds)->when(RoadTaxAccess::isManager($user), fn ($w) => $w->orWhereNull('revenue_centre_id')))
            ->orderBy('number')->limit(400)->get(['id', 'number', 'category', 'revenue_centre_id']);

        return view('road-taxes.vehicles.create', [
            'mode' => $request->query('mode') === 'existing' ? 'existing' : 'new',
            'offices' => $offices, 'plates' => $plates, 'types' => VehicleType::options(),
            'agents' => RoadAgent::active()->orderBy('code')->get(), 'fees' => $this->feeHints(),
            'plateCategories' => RoadListItem::entries(RoadListItem::VEHICLE_TYPE)->map(fn (RoadListItem $t) => $t->plateCategory()->value)->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $existing = $request->input('mode') === 'existing';
        $data = $request->validate([
            'mode' => ['required', 'in:new,existing'], 'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
            'plate_id' => ['nullable', 'integer', 'exists:plates,id'], 'plate_number' => [$existing ? 'required' : 'nullable', 'string', 'max:20'],
            ...$this->vehicleRules(),
            'owner_name' => ['required', 'string', 'max:200'], 'owner_phone' => ['nullable', 'string', 'max:30'], 'owner_address' => ['nullable', 'string', 'max:255'], 'owner_tin' => ['nullable', 'string', 'max:30'],
            'registered_on' => [$existing ? 'nullable' : 'required', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'receipt_reference' => [$existing ? 'nullable' : 'required', 'string', 'max:100'],
            'road_agent_id' => ['nullable', 'integer', 'exists:road_agents,id'], 'number' => ['nullable', 'string', 'max:60'],
            'with_licence' => ['nullable', 'boolean'], 'licence_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], ['receipt_reference.required' => 'Give the receipt or payment reference of the fee.']);
        $vehicle = $existing ? $this->roadTax->addExistingVehicle($data, $request->user()) : $this->roadTax->registerVehicle($data, $request->user());

        return redirect()->route('road-taxes.vehicles.show', $vehicle)->with('status', $vehicle->plate_number.($existing ? ' added to the register.' : ' registered.'));
    }

    public function show(Request $request, Vehicle $vehicle): View
    {
        $user = $request->user();
        abort_unless(RoadTaxAccess::canSeeOffice($user, $vehicle->revenue_centre_id), 403);
        $vehicle->load('office', 'creator', 'papers.office', 'papers.agent', 'papers.issuer', 'plate', 'offences');
        $canWork = $vehicle->status === VehicleStatus::Active && RoadTaxAccess::workOffices($user)->isNotEmpty();

        return view('road-taxes.vehicles.show', [
            'vehicle' => $vehicle, 'canWork' => $canWork, 'canEdit' => RoadTaxAccess::canWorkAt($user, $vehicle->revenue_centre_id),
            'kinds' => RoadPaperKind::forVehicleOptions(), 'offices' => RoadTaxAccess::workOffices($user), 'agents' => RoadAgent::active()->orderBy('code')->get(),
            'fees' => $this->feeHints($vehicle->vehicle_type), 'statuses' => VehicleStatus::options(), 'isManager' => RoadTaxAccess::isManager($user),
        ]);
    }

    public function edit(Request $request, Vehicle $vehicle): View
    {
        abort_unless(RoadTaxAccess::canWorkAt($request->user(), $vehicle->revenue_centre_id), 403);

        return view('road-taxes.vehicles.edit', ['vehicle' => $vehicle, 'types' => VehicleType::options($vehicle->vehicle_type)]);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            ...$this->vehicleRules($vehicle),
            'owner_phone' => ['nullable', 'string', 'max:30'], 'owner_address' => ['nullable', 'string', 'max:255'], 'owner_tin' => ['nullable', 'string', 'max:30'], 'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->roadTax->updateVehicle($vehicle, $data, $request->user());

        return redirect()->route('road-taxes.vehicles.show', $vehicle)->with('status', 'Vehicle details saved.');
    }

    public function paper(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(RoadPaperKind::forVehicleOptions()))], 'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
            'issued_on' => ['required', 'date'], 'expires_on' => ['nullable', 'date'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'receipt_reference' => ['required', 'string', 'max:100'], 'road_agent_id' => ['nullable', 'integer', 'exists:road_agents,id'], 'number' => ['nullable', 'string', 'max:60'],
            'new_owner_name' => ['nullable', 'string', 'max:200'], 'new_owner_phone' => ['nullable', 'string', 'max:30'], 'new_owner_address' => ['nullable', 'string', 'max:255'], 'new_owner_tin' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:250'],
        ], ['receipt_reference.required' => 'Give the receipt or payment reference of the fee.']);
        $paper = $this->roadTax->issuePaper($vehicle, RoadListItem::paper($data['kind']), $data, $request->user());

        return back()->with('status', $paper->kind->label().' '.$paper->number.' recorded.');
    }

    public function status(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(VehicleStatus::class)], 'note' => ['required', 'string', 'max:500']], ['note.required' => 'Say why.']);
        $this->roadTax->setStatus($vehicle, VehicleStatus::from($data['status']), $data['note'], $request->user());

        return back()->with('status', 'Vehicle status saved.');
    }

    private function vehicleRules(?Vehicle $vehicle = null): array
    {
        return [
            'vehicle_type' => ['required', Rule::in(array_keys(VehicleType::options($vehicle?->vehicle_type)))], 'make' => ['nullable', 'string', 'max:60'], 'model' => ['nullable', 'string', 'max:60'],
            'colour' => ['nullable', 'string', 'max:30'], 'year' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'chassis_number' => ['nullable', 'string', 'max:40', Rule::unique('vehicles', 'chassis_number')->ignore($vehicle?->id)], 'engine_number' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** Fees and validity by paper kind (and vehicle type), for the forms' hints. @return array<string, array<string, array{amount: ?float, expires_on: ?string}>> */
    private function feeHints(?RoadListItem $only = null): array
    {
        $out = [];
        foreach ($only ? [$only] : RoadListItem::entries(RoadListItem::VEHICLE_TYPE)->filter->is_active as $type) {
            foreach (RoadListItem::entries(RoadListItem::PAPER)->filter->is_active as $kind) {
                $out[$type->value][$kind->value] = RoadTaxService::feeFor($kind, $type, CarbonImmutable::today());
            }
        }

        return $out;
    }
}
