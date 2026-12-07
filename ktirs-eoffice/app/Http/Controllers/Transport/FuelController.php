<?php

namespace App\Http\Controllers\Transport;

use App\Http\Controllers\Controller;
use App\Models\FleetDriver;
use App\Models\FleetFuel;
use App\Models\FleetVehicle;
use App\Services\Transport\WorkshopService;
use App\Support\TransportAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The fuel log. */
class FuelController extends Controller
{
    public function __construct(private WorkshopService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(TransportAccess::seesAll($user), 403);
        $filters = $request->validate(['vehicle' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfMonth())->toDateString();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->toDateString();
        $query = FleetFuel::with('vehicle', 'driver', 'recorder')->whereBetween('filled_on', [$from, $to])
            ->when($filters['vehicle'] ?? null, fn ($q, $v) => $q->where('fleet_vehicle_id', $v));
        $sum = (clone $query)->selectRaw('count(*) as n, sum(litres) as litres, sum(amount) as amount')->toBase()->first();
        $officer = TransportAccess::isOfficer($user);

        return view('transport.fuel.index', [
            'fills' => $query->orderByDesc('filled_on')->orderByDesc('id')->paginate(30)->withQueryString(), 'sum' => $sum,
            'filters' => ['from' => $from, 'to' => $to, 'vehicle' => $filters['vehicle'] ?? null], 'officer' => $officer, 'manager' => TransportAccess::isManager($user),
            'vehicles' => FleetVehicle::active()->orderBy('plate_number')->get(['id', 'plate_number', 'make', 'model', 'odometer', 'driver_id']),
            'drivers' => $officer ? FleetDriver::active()->with('user:id,name')->get()->sortBy('user.name') : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fleet_vehicle_id' => ['required', 'integer', 'exists:fleet_vehicles,id'], 'filled_on' => ['required', 'date'],
            'litres' => ['required', 'numeric', 'min:0.5', 'max:2000'], 'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'], 'station' => ['nullable', 'string', 'max:255'], 'receipt_no' => ['nullable', 'string', 'max:60'],
            'driver_id' => ['nullable', 'integer', 'exists:users,id'], 'trip_request_id' => ['nullable', 'integer', 'exists:trip_requests,id'], 'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $fill = $this->service->recordFuel($data, $request->user());

        return back()->with('status', 'Fuel recorded for '.$fill->vehicle->plate_number.'.');
    }

    public function destroy(Request $request, FleetFuel $fill): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->deleteFuel($fill, $data['reason'], $request->user());

        return back()->with('status', 'Fuel entry deleted.');
    }
}
