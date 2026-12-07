<?php

namespace App\Http\Controllers\Transport;

use App\Enums\FleetStatus;
use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\FleetDriver;
use App\Models\FleetVehicle;
use App\Models\TripRequest;
use App\Models\User;
use App\Services\Transport\TransportPdf;
use App\Services\Transport\TripService;
use App\Support\TransportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Vehicle requests: anyone's own, the ones to approve, the transport unit's queue, a driver's trips. */
class TripController extends Controller
{
    private const VIEWS = ['raised', 'approve', 'driving', 'open', 'waiting', 'out', 'overdue', 'unit', 'all'];

    public function __construct(private TripService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $officer = TransportAccess::isOfficer($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'in:'.implode(',', [...self::VIEWS, ...array_keys(TripStatus::options())])],
            'date' => ['nullable', 'date'],
        ]);
        $toApprove = TransportAccess::awaitingApproval(TripRequest::query(), $user)->count();
        $status = $filters['status'] ?? ($officer ? 'waiting' : ($toApprove ? 'approve' : 'raised'));
        $base = $status === 'approve' ? TransportAccess::awaitingApproval(TripRequest::query(), $user) : TransportAccess::scopeTrips(TripRequest::query(), $user);
        $trips = $base->with('requester', 'vehicle', 'driver', 'department', 'directorate')
            ->when($status === 'raised', fn ($q) => $q->where(fn ($w) => $w->where('requester_id', $user->id)->orWhere('created_by', $user->id)))
            ->when($status === 'driving', fn ($q) => $q->where('driver_id', $user->id))
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'waiting', fn ($q) => $q->where('status', TripStatus::Approved->value))
            ->when($status === 'out', fn ($q) => $q->where('status', TripStatus::Allocated->value))
            ->when($status === 'overdue', fn ($q) => $q->where('status', TripStatus::Allocated->value)->where('returns_at', '<', now()))
            ->when($status === 'unit', fn ($q) => $q->where('requester_id', '!=', $user->id))
            ->when(! in_array($status, self::VIEWS, true), fn ($q) => $q->where('status', $status))
            ->when($filters['date'] ?? null, fn ($q, $d) => $q->whereDate('departs_at', '<=', $d)->whereDate('returns_at', '>=', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('destination', 'like', "%{$t}%")
                ->orWhereHas('requester', fn ($r) => $r->where('name', 'like', "%{$t}%")->orWhere('staff_id', 'like', "%{$t}%"))
                ->orWhereHas('vehicle', fn ($v) => $v->where('plate_number', 'like', "%{$t}%"))))
            ->orderByRaw('case when status in (?, ?, ?) then 0 else 1 end', array_map(fn ($s) => $s->value, TripStatus::open()))
            ->when(in_array($status, ['raised', 'all', 'unit', 'driving'], true) || ! in_array($status, self::VIEWS, true),
                fn ($q) => $q->orderByDesc('departs_at'), fn ($q) => $q->orderBy('departs_at'))
            ->paginate(25)->withQueryString();

        return view('transport.trips.index', [
            'trips' => $trips, 'filters' => ['status' => $status] + $filters, 'statuses' => TripStatus::options(), 'officer' => $officer,
            'toApprove' => $toApprove, 'driver' => TransportAccess::isDriver($user), 'unit' => TransportAccess::seesUnitTrips($user),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $officer = TransportAccess::isOfficer($user);
        $approver = TransportAccess::approverFor($user);

        return view('transport.trips.create', [
            'officer' => $officer, 'approver' => $approver,
            'people' => $officer ? User::active()->orderBy('name')->get(['id', 'name', 'staff_id']) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'requester_id' => ['nullable', 'integer', 'exists:users,id'], 'destination' => ['required', 'string', 'max:255'], 'purpose' => ['required', 'string', 'max:2000'],
            'departs_at' => ['required', 'date'], 'returns_at' => ['required', 'date'], 'passengers' => ['required', 'integer', 'min:1', 'max:60'],
            'passenger_names' => ['nullable', 'string', 'max:2000'],
        ]);
        $trip = $this->service->request($data, $request->user());

        return redirect()->route('transport.trips.show', $trip)->with('status', 'Request '.$trip->number.' sent'.($trip->approver_id ? ' to '.$trip->approver->name.' for approval.' : ' to the transport unit.'));
    }

    public function show(Request $request, TripRequest $trip): View
    {
        $user = $request->user();
        abort_unless(TransportAccess::canSeeTrip($user, $trip), 403);
        $officer = TransportAccess::isOfficer($user);
        $trip->load('requester', 'approver', 'decider', 'vehicle', 'driver', 'allocator', 'completer', 'canceller', 'creator', 'department', 'directorate', 'fuel');
        $allocating = $officer && in_array($trip->status, [TripStatus::Approved, TripStatus::Allocated], true);

        return view('transport.trips.show', [
            'trip' => $trip, 'officer' => $officer, 'canApprove' => TransportAccess::canApprove($user, $trip),
            'canComplete' => $trip->status === TripStatus::Allocated && $trip->departs_at->isPast() && ($officer || $trip->driver_id === $user->id),
            'canCancel' => $trip->status->isOpen() && ($officer || in_array($user->id, [$trip->requester_id, $trip->created_by], true)),
            'canPrint' => $trip->status === TripStatus::Allocated && ($officer || in_array($user->id, [$trip->requester_id, $trip->driver_id], true)),
            'vehicles' => $allocating ? $this->vehicleChoices($trip) : collect(),
            'drivers' => $allocating ? $this->driverChoices($trip) : collect(),
        ]);
    }

    public function approve(Request $request, TripRequest $trip): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->approve($trip, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Approved. The transport unit has been told.');
    }

    public function reject(Request $request, TripRequest $trip): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->reject($trip, $data['reason'], $request->user());

        return back()->with('status', 'Not approved. '.$trip->requester->name.' has been told.');
    }

    public function allocate(Request $request, TripRequest $trip): RedirectResponse
    {
        $data = $request->validate([
            'fleet_vehicle_id' => ['required', 'integer', 'exists:fleet_vehicles,id'], 'driver_id' => ['required', 'integer', 'exists:users,id'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $warnings = $this->service->allocate($trip, FleetVehicle::findOrFail($data['fleet_vehicle_id']), User::findOrFail($data['driver_id']), $data['note'] ?? null, $request->user());

        return back()->with('status', 'Allocated. Print the trip authority for the driver.'.($warnings ? ' Note: '.implode(' ', $warnings) : ''));
    }

    public function complete(Request $request, TripRequest $trip): RedirectResponse
    {
        $data = $request->validate([
            'odometer_out' => ['required', 'integer', 'min:0', 'max:9999999'], 'odometer_in' => ['required', 'integer', 'min:0', 'max:9999999'],
            'returned_at' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->complete($trip, $data, $request->user());

        return back()->with('status', 'Trip closed: '.number_format($data['odometer_in'] - $data['odometer_out']).' km.');
    }

    public function cancel(Request $request, TripRequest $trip): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->cancel($trip, $data['reason'], $request->user());

        return back()->with('status', 'Request cancelled.');
    }

    public function authority(Request $request, TripRequest $trip, TransportPdf $pdf): Response
    {
        $user = $request->user();
        abort_unless(TransportAccess::isOfficer($user) || in_array($user->id, [$trip->requester_id, $trip->driver_id], true), 403);
        abort_unless($trip->status === TripStatus::Allocated, 404);

        return $pdf->tripAuthority($trip);
    }

    /** Vehicles on the road, marked when papers have expired or they are out at that time. */
    private function vehicleChoices(TripRequest $trip)
    {
        $busy = TripRequest::overlapping($trip->departs_at, $trip->returns_at)->whereKeyNot($trip->id)->pluck('number', 'fleet_vehicle_id');

        // The pool first; vehicles attached to an office or an officer are marked, so they are not taken by mistake
        return FleetVehicle::where('status', FleetStatus::Active->value)->with('department', 'directorate', 'officer')->orderBy('plate_number')->get()
            ->sortBy(fn ($v) => ($v->directorate_id || $v->assigned_user_id) ? 1 : 0)->values()->map(function ($v) use ($busy) {
                $why = array_filter([isset($busy[$v->id]) ? 'on '.$busy[$v->id] : null, $v->expiredPapers() ? implode(', ', $v->expiredPapers()).' expired' : null]);
                $attached = $v->officer ? 'official vehicle of '.$v->officer->name : ($v->directorate_id ? $v->attachedTo() : null);

                return ['id' => $v->id, 'label' => $v->label().($v->seats ? ' · '.$v->seats.' seats' : '').($attached ? ' · '.$attached : '').($why ? ' — '.implode('; ', $why) : ''),
                    'blocked' => (bool) $why, 'driver_id' => $v->driver_id];
            });
    }

    private function driverChoices(TripRequest $trip)
    {
        $busy = TripRequest::overlapping($trip->departs_at, $trip->returns_at)->whereKeyNot($trip->id)->pluck('number', 'driver_id');

        return FleetDriver::active()->with('user')->get()->sortBy(fn ($d) => $d->user->name)->map(function ($d) use ($busy) {
            $why = array_filter([isset($busy[$d->user_id]) ? 'on '.$busy[$d->user_id] : null, $d->licenceState() === 'expired' ? 'licence expired' : null]);

            return ['id' => $d->user_id, 'label' => $d->user->name.($why ? ' — '.implode('; ', $why) : ''), 'blocked' => (bool) $why];
        })->values();
    }
}
