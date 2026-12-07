<?php

namespace App\Http\Controllers\Transport;

use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\FleetDriver;
use App\Models\TripRequest;
use App\Models\User;
use App\Services\Transport\FleetService;
use App\Support\TransportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The drivers' list: who may drive the Service's vehicles, and their licences. */
class DriverController extends Controller
{
    public function __construct(private FleetService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(TransportAccess::seesAll($user), 403);
        $drivers = FleetDriver::with('user.department', 'user.directorate')->get()->sortBy([['is_active', 'desc'], fn ($a, $b) => strcmp($a->user->name, $b->user->name)])->values();
        $since = today()->startOfYear();
        $done = TripRequest::where('status', TripStatus::Completed->value)->where('departs_at', '>=', $since)->whereIn('driver_id', $drivers->pluck('user_id'))->get()->groupBy('driver_id');
        $out = TripRequest::where('status', TripStatus::Allocated->value)->whereIn('driver_id', $drivers->pluck('user_id'))->get()->groupBy('driver_id');
        $manager = TransportAccess::isManager($user);

        return view('transport.drivers.index', [
            'drivers' => $drivers, 'manager' => $manager, 'since' => $since,
            'tripsDone' => $done->map(fn ($s) => ['count' => $s->count(), 'km' => $s->sum(fn ($t) => $t->km() ?? 0)]), 'tripsOut' => $out->map->count(),
            'people' => $manager ? User::active()->whereNotIn('id', $drivers->pluck('user_id'))->orderBy('name')->get(['id', 'name', 'staff_id']) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['user_id' => ['required', 'integer', 'exists:users,id']]);
        $driver = $this->service->addDriver($data, $request->user());

        return back()->with('status', $driver->user->name.' added to the drivers\' list.');
    }

    public function update(Request $request, FleetDriver $driver): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['is_active' => ['required', 'boolean']]);
        $this->service->updateDriver($driver, $data, $request->user());

        return back()->with('status', 'Saved.');
    }

    private function rules(): array
    {
        return [
            'licence_number' => ['required', 'string', 'max:60'], 'licence_class' => ['nullable', 'string', 'max:20'], 'licence_expires_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
