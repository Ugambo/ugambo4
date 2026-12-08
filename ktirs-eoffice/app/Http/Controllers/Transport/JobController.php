<?php

namespace App\Http\Controllers\Transport;

use App\Enums\MaintenanceKind;
use App\Http\Controllers\Controller;
use App\Models\FleetJob;
use App\Models\FleetVehicle;
use App\Models\Setting;
use App\Services\Transport\WorkshopService;
use App\Support\TransportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Maintenance jobs: services, repairs, tyres, batteries, accidents. */
class JobController extends Controller
{
    public function __construct(private WorkshopService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(TransportAccess::seesAll($user), 403);
        $filters = $request->validate([
            'status' => ['nullable', 'in:open,done,all'], 'kind' => ['nullable', Rule::enum(MaintenanceKind::class)], 'vehicle' => ['nullable', 'integer'],
        ]);
        $status = $filters['status'] ?? 'open';
        $jobs = FleetJob::with('vehicle', 'recorder')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['vehicle'] ?? null, fn ($q, $v) => $q->where('fleet_vehicle_id', $v))
            ->orderByDesc('opened_on')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('transport.jobs.index', [
            'jobs' => $jobs, 'filters' => ['status' => $status] + $filters, 'kinds' => MaintenanceKind::options(), 'officer' => TransportAccess::isOfficer($user),
            'vehicles' => FleetVehicle::active()->orderBy('plate_number')->get(['id', 'plate_number', 'make', 'model', 'odometer']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fleet_vehicle_id' => ['required', 'integer', 'exists:fleet_vehicles,id'], 'kind' => ['required', Rule::enum(MaintenanceKind::class)],
            'description' => ['required', 'string', 'max:2000'], 'workshop' => ['nullable', 'string', 'max:255'], 'opened_on' => ['required', 'date'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'], 'off_road' => ['nullable', 'boolean'],
        ]);
        $job = $this->service->openJob($data, $request->user());

        return redirect()->route('transport.jobs.show', $job)->with('status', 'Job '.$job->number.' opened.');
    }

    public function show(Request $request, FleetJob $job): View
    {
        $user = $request->user();
        abort_unless(TransportAccess::seesAll($user), 403);
        $job->load('vehicle', 'recorder', 'closer');
        $interval = (int) Setting::get('transport_service_interval_km', 5000);

        return view('transport.jobs.show', [
            'job' => $job, 'officer' => TransportAccess::isOfficer($user),
            'suggestKm' => $job->kind === MaintenanceKind::Service ? max($job->odometer ?? 0, $job->vehicle->odometer) + $interval : $job->vehicle->next_service_km,
            'suggestOn' => $job->kind === MaintenanceKind::Service ? today()->addMonths((int) Setting::get('transport_service_interval_months', 6))->toDateString() : $job->vehicle->next_service_on?->toDateString(),
        ]);
    }

    public function close(Request $request, FleetJob $job): RedirectResponse
    {
        $data = $request->validate([
            'closed_on' => ['required', 'date'], 'work_done' => ['required', 'string', 'max:2000'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'payment_ref' => ['nullable', 'string', 'max:100'], 'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'next_service_km' => ['nullable', 'integer', 'min:0', 'max:9999999'], 'next_service_on' => ['nullable', 'date'],
        ]);
        $this->service->closeJob($job, $data, $request->user());

        return back()->with('status', 'Job closed.');
    }
}
