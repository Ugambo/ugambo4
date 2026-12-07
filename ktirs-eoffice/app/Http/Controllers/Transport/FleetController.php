<?php

namespace App\Http\Controllers\Transport;

use App\Enums\FleetDisposal;
use App\Enums\FleetKind;
use App\Enums\FleetStatus;
use App\Enums\FuelType;
use App\Enums\MaintenanceKind;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\FleetDriver;
use App\Models\FleetVehicle;
use App\Models\User;
use App\Services\Transport\FleetService;
use App\Services\Transport\WorkshopService;
use App\Support\ExpiryState;
use App\Support\TransportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The fleet register: every vehicle, its papers, where it is attached, and its history. */
class FleetController extends Controller
{
    public function __construct(private FleetService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(TransportAccess::seesAll($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::enum(FleetKind::class)],
            'status' => ['nullable', 'string', 'in:fleet,papers,service,all,'.implode(',', array_keys(FleetStatus::options()))],
        ]);
        $status = $filters['status'] ?? 'fleet';
        $vehicles = FleetVehicle::query()->with('directorate', 'department', 'driver', 'officer')
            ->when(in_array($status, ['fleet', 'papers', 'service'], true), fn ($q) => $q->active())
            ->when(! in_array($status, ['fleet', 'papers', 'service', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('plate_number', 'like', "%{$t}%")->orWhere('fleet_no', 'like', "%{$t}%")
                ->orWhere('make', 'like', "%{$t}%")->orWhere('model', 'like', "%{$t}%")->orWhere('chassis_number', 'like', "%{$t}%")
                ->orWhereHas('driver', fn ($d) => $d->where('name', 'like', "%{$t}%"))->orWhereHas('officer', fn ($d) => $d->where('name', 'like', "%{$t}%"))))
            ->orderBy('plate_number')->get()
            ->when($status === 'papers', fn ($c) => $c->filter(fn ($v) => $v->papersToRenew() !== [] || collect(FleetVehicle::PAPERS)->keys()->contains(fn ($p) => $v->{$p} === null)))
            ->when($status === 'service', fn ($c) => $c->filter(fn ($v) => $v->serviceDue()));

        return view('transport.fleet.index', [
            'vehicles' => $vehicles, 'filters' => ['status' => $status] + $filters, 'statuses' => FleetStatus::options(), 'kinds' => FleetKind::options(),
            'officer' => TransportAccess::isOfficer($user),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(TransportAccess::isOfficer($request->user()), 403);

        return view('transport.fleet.form', ['vehicle' => new FleetVehicle(['fuel_type' => FuelType::Petrol]), 'kinds' => FleetKind::options(), 'fuels' => FuelType::options()] + $this->places());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + [
            'fleet_no' => ['nullable', 'string', 'max:60'], 'odometer' => ['required', 'integer', 'min:0', 'max:9999999'],
            'insurance_expires_on' => ['nullable', 'date'], 'licence_expires_on' => ['nullable', 'date'], 'roadworthiness_expires_on' => ['nullable', 'date'],
            'next_service_km' => ['nullable', 'integer', 'min:0', 'max:9999999'], 'next_service_on' => ['nullable', 'date'],
        ] + $this->attachRules());
        $vehicle = $this->service->register($data, $request->user());

        return redirect()->route('transport.fleet.show', $vehicle)->with('status', $vehicle->plate_number.' added to the fleet.');
    }

    public function show(Request $request, FleetVehicle $vehicle): View
    {
        $user = $request->user();
        abort_unless(TransportAccess::seesAll($user), 403);
        $officer = TransportAccess::isOfficer($user);
        $vehicle->load('directorate', 'department', 'driver', 'officer', 'creator', 'disposer', 'events.user');
        $fills = $vehicle->fuel()->with('driver')->limit(10)->get();

        return view('transport.fleet.show', [
            'vehicle' => $vehicle, 'officer' => $officer, 'manager' => TransportAccess::isManager($user),
            'papers' => collect(FleetVehicle::PAPERS)->map(fn ($label, $col) => ['label' => $label, 'col' => $col, 'date' => $vehicle->{$col},
                'state' => ExpiryState::label($vehicle->{$col}), 'classes' => ExpiryState::classes($vehicle->{$col})]),
            'trips' => $vehicle->trips()->with('requester', 'driver')->limit(10)->get(), 'fills' => $fills,
            'kmPerLitre' => WorkshopService::kmPerLitre($vehicle->fuel()->where('filled_on', '>=', today()->subYear()->toDateString())->get()),
            'jobs' => $vehicle->jobs()->limit(10)->get(), 'methods' => FleetDisposal::options(), 'jobKinds' => MaintenanceKind::options(),
        ] + ($officer ? $this->places() : []));
    }

    public function edit(Request $request, FleetVehicle $vehicle): View
    {
        abort_unless(TransportAccess::isOfficer($request->user()), 403);

        return view('transport.fleet.form', ['vehicle' => $vehicle, 'kinds' => FleetKind::options(), 'fuels' => FuelType::options()]);
    }

    public function update(Request $request, FleetVehicle $vehicle): RedirectResponse
    {
        $this->service->update($vehicle, $request->validate($this->rules()), $request->user());

        return redirect()->route('transport.fleet.show', $vehicle)->with('status', 'Saved.');
    }

    public function attach(Request $request, FleetVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate($this->attachRules() + ['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->attach($vehicle, $data, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Attachment recorded.');
    }

    public function papers(Request $request, FleetVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'paper' => ['required', Rule::in(array_keys(FleetVehicle::PAPERS))], 'expires_on' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->renewPapers($vehicle, $data['paper'], $data['expires_on'], $data['note'] ?? null, $request->user());

        return back()->with('status', FleetVehicle::PAPERS[$data['paper']].' renewed.');
    }

    public function odometer(Request $request, FleetVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate(['odometer' => ['required', 'integer', 'min:0', 'max:9999999'], 'reason' => ['required', 'string', 'max:1000']]);
        $this->service->correctOdometer($vehicle, (int) $data['odometer'], $data['reason'], $request->user());

        return back()->with('status', 'Odometer corrected.');
    }

    /** Ground the vehicle, or put it back on the road. */
    public function status(Request $request, FleetVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:ground,restore'], 'note' => ['nullable', 'required_if:action,ground', 'string', 'max:1000']],
            ['note.required_if' => 'Say why it is grounded.']);
        $data['action'] === 'ground'
            ? $this->service->ground($vehicle, $data['note'], $request->user())
            : $this->service->restore($vehicle, $data['note'] ?? null, $request->user());

        return back()->with('status', $data['action'] === 'ground' ? $vehicle->plate_number.' grounded.' : $vehicle->plate_number.' is back on the road.');
    }

    public function dispose(Request $request, FleetVehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::enum(FleetDisposal::class)], 'disposed_on' => ['required', 'date'], 'disposal_note' => ['required', 'string', 'max:2000'],
        ], ['disposal_note.required' => 'Give the approval (memo or board reference) and any proceeds.']);
        $this->service->dispose($vehicle, $data['method'], $data['disposed_on'], $data['disposal_note'], $request->user());

        return back()->with('status', $vehicle->plate_number.' disposed of.');
    }

    private function rules(): array
    {
        return [
            'plate_number' => ['required', 'string', 'max:20'], 'kind' => ['required', Rule::enum(FleetKind::class)], 'make' => ['required', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'], 'year' => ['nullable', 'integer', 'min:1970', 'max:'.(today()->year + 1)], 'colour' => ['nullable', 'string', 'max:40'],
            'chassis_number' => ['nullable', 'string', 'max:60'], 'engine_number' => ['nullable', 'string', 'max:60'], 'fuel_type' => ['required', Rule::enum(FuelType::class)],
            'seats' => ['nullable', 'integer', 'min:1', 'max:80'], 'acquired_on' => ['nullable', 'date', 'before_or_equal:today'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function attachRules(): array
    {
        return [
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'], 'driver_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    private function places(): array
    {
        return [
            'people' => User::active()->orderBy('name')->get(['id', 'name', 'staff_id']),
            'directorates' => Directorate::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Department::where('is_active', true)->where('type', '!=', 'desk')->with('directorate:id,abbreviation')->orderBy('name')->get(['id', 'name', 'directorate_id']),
            'driverChoices' => FleetDriver::active()->with('user:id,name')->get()->sortBy('user.name')->map(fn ($d) => ['id' => $d->user_id, 'name' => $d->user->name])->values(),
        ];
    }
}
