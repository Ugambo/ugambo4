<?php

namespace App\Services\Transport;

use App\Enums\FleetKind;
use App\Enums\FleetStatus;
use App\Enums\MaintenanceKind;
use App\Enums\TripStatus;
use App\Models\Directorate;
use App\Models\FleetDriver;
use App\Models\FleetFuel;
use App\Models\FleetJob;
use App\Models\FleetVehicle;
use App\Models\Setting;
use App\Models\TripRequest;
use App\Support\ExpiryState;
use App\Support\TransportAccess;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Transport reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV and
 * PDF exports. Filters: from, to (dates) and user (heads of department see their own trips only).
 */
class TransportReportService
{
    public const REPORTS = [
        'fleet' => ['Fleet and papers', 'Vehicles in the fleet today by kind and where they stand, papers expired or expiring, services due, and drivers\' licences to renew.'],
        'trips' => ['Trips', 'Vehicle requests for trips leaving in the period, by department; and trips completed by vehicle and by driver, with the distance driven.'],
        'fuel' => ['Fuel', 'Fuel bought in the period for each vehicle: litres, amount, the average price and the kilometres per litre.'],
        'maintenance' => ['Maintenance', 'Workshop jobs opened in the period by vehicle and by kind, what they cost and how long vehicles were off the road.'],
        'costs' => ['Running cost', 'What each vehicle cost to run in the period (fuel and maintenance) against the distance driven on completed trips.'],
    ];

    /** Reports open to heads of department (for their own people). */
    public const FOR_HEADS = ['trips'];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'fleet' => $this->fleet(),
            'trips' => $this->trips($f),
            'fuel' => $this->fuel($f),
            'maintenance' => $this->maintenance($f),
            'costs' => $this->costs($f),
        };
    }

    private static function money($n): string
    {
        return number_format((float) $n, 2);
    }

    private static function km($n): string
    {
        return number_format((int) $n);
    }

    private static function link(FleetVehicle $v): array
    {
        return ['text' => $v->plate_number, 'url' => route('transport.fleet.show', $v)];
    }

    private function between(array $f): array
    {
        return [$f['from'], $f['to']];
    }

    private function fleet(): array
    {
        $vehicles = FleetVehicle::active()->with('directorate', 'department', 'driver', 'officer')->orderBy('plate_number')->get();
        $statuses = [FleetStatus::Active, FleetStatus::UnderRepair, FleetStatus::Grounded];
        $byKind = collect(FleetKind::cases())->map(function ($k) use ($vehicles, $statuses) {
            $set = $vehicles->where('kind', $k);

            return [$k->label(), ...array_map(fn ($s) => $set->where('status', $s)->count(), $statuses), $set->count()];
        })->filter(fn ($r) => end($r) > 0)->values()->all();
        $papers = $vehicles->flatMap(fn ($v) => collect(FleetVehicle::PAPERS)->map(fn ($label, $col) => [$v, $label, $v->{$col}]))
            ->filter(fn ($p) => in_array(ExpiryState::of($p[2]), ['expired', 'expiring', 'missing'], true))
            ->sortBy(fn ($p) => $p[2]?->timestamp ?? 0)
            ->map(fn ($p) => [self::link($p[0]), trim($p[0]->make.' '.$p[0]->model), $p[1], $p[2]?->format('j M Y') ?? '—', ExpiryState::label($p[2]), $p[0]->attachedTo()])->values()->all();
        $service = $vehicles->filter(fn ($v) => $v->serviceDue())
            ->map(fn ($v) => [self::link($v), trim($v->make.' '.$v->model), self::km($v->odometer), $v->next_service_km ? self::km($v->next_service_km) : '—',
                $v->next_service_on?->format('j M Y') ?? '—', $v->serviceOverdue() ? 'Overdue' : 'Due soon'])->values()->all();
        $drivers = FleetDriver::active()->with('user')->get()->filter(fn ($d) => in_array($d->licenceState(), ['expired', 'expiring'], true))->sortBy('licence_expires_on')
            ->map(fn ($d) => [$d->user->name, $d->user->staff_id, $d->licence_number, $d->licence_expires_on->format('j M Y'), $d->licenceLabel()])->values()->all();
        $disposed = FleetVehicle::where('status', FleetStatus::Disposed->value)->count();

        return ['tables' => [
            ['title' => 'By kind and where they stand', 'rows' => $byKind,
                'columns' => [['Kind', 'left'], ...array_map(fn ($s) => [$s->label(), 'right'], $statuses), ['Total', 'right']],
                'foot' => $byKind ? ['Total', ...array_map(fn ($s) => $vehicles->where('status', $s)->count(), $statuses), $vehicles->count()] : null,
                'note' => $disposed ? $disposed.' vehicle(s) disposed of are not counted.' : null],
            ['title' => 'Papers expired, expiring or not recorded', 'rows' => $papers,
                'columns' => [['Plate', 'left'], ['Vehicle', 'left'], ['Paper', 'left'], ['Expires', 'left'], ['State', 'left'], ['Attached to', 'left']], 'foot' => null,
                'note' => 'Expiring: within '.(int) Setting::get('transport_papers_notice_days', 30).' days. A vehicle with expired papers cannot be given a trip.'],
            ['title' => 'Services due', 'rows' => $service,
                'columns' => [['Plate', 'left'], ['Vehicle', 'left'], ['Odometer (km)', 'right'], ['Service at (km)', 'right'], ['Service by', 'left'], ['State', 'left']], 'foot' => null,
                'note' => 'Due soon: within '.(int) Setting::get('transport_service_notice_km', 500).' km or '.(int) Setting::get('transport_service_notice_days', 14).' days.'],
            ['title' => 'Drivers\' licences to renew', 'rows' => $drivers,
                'columns' => [['Driver', 'left'], ['Staff ID', 'left'], ['Licence', 'left'], ['Expires', 'left'], ['State', 'left']], 'foot' => null, 'note' => null],
        ]];
    }

    private function trips(array $f): array
    {
        $trips = TransportAccess::scopeTrips(TripRequest::query(), $f['user'])->with('vehicle', 'driver')
            ->whereBetween('departs_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $names = Directorate::pluck('name', 'id');
        $line = fn ($label, Collection $set) => [
            $label, $set->count(), $set->whereNotIn('status', [TripStatus::PendingApproval, TripStatus::Rejected, TripStatus::Cancelled])->count(),
            $set->where('status', TripStatus::Completed)->count(), $set->where('status', TripStatus::Rejected)->count(), $set->where('status', TripStatus::Cancelled)->count(),
            $set->whereIn('status', TripStatus::open())->count(), self::km($set->sum(fn ($t) => $t->km() ?? 0)),
        ];
        $byDept = $trips->groupBy(fn ($t) => (int) $t->directorate_id)->map(fn ($set, $id) => $line($names[$id] ?? 'Executive Chairman\'s office', $set))->sortBy(0)->values()->all();
        $done = $trips->where('status', TripStatus::Completed);
        $byVehicle = $done->filter(fn ($t) => $t->vehicle)->groupBy('fleet_vehicle_id')->map(fn ($set) => [
            self::link($set->first()->vehicle), trim($set->first()->vehicle->make.' '.$set->first()->vehicle->model), $set->count(), self::km($set->sum(fn ($t) => $t->km() ?? 0)),
            number_format($set->sum(fn ($t) => $t->departs_at->diffInHours($t->returned_at ?? $t->returns_at)) / 24, 1),
        ])->sortBy(fn ($r) => $r[0]['text'])->values()->all();
        $byDriver = $done->filter(fn ($t) => $t->driver)->groupBy('driver_id')->map(fn ($set) => [
            $set->first()->driver->name, $set->count(), self::km($set->sum(fn ($t) => $t->km() ?? 0)),
            $set->filter(fn ($t) => $t->returned_at && $t->returned_at->gt($t->returns_at->copy()->addHours(2)))->count(),
        ])->sortBy(0)->values()->all();

        return ['tables' => [
            ['title' => 'Requests by department', 'rows' => $byDept,
                'columns' => [['Department', 'left'], ['Asked', 'right'], ['Approved', 'right'], ['Completed', 'right'], ['Not approved', 'right'], ['Cancelled', 'right'], ['Still open', 'right'], ['Km driven', 'right']],
                'foot' => $byDept ? $line('Total', $trips) : null, 'note' => 'By the date the trip was to leave.'],
            ['title' => 'Completed trips by vehicle', 'rows' => $byVehicle,
                'columns' => [['Plate', 'left'], ['Vehicle', 'left'], ['Trips', 'right'], ['Km', 'right'], ['Days out', 'right']],
                'foot' => $byVehicle ? ['Total', '', $done->count(), self::km($done->sum(fn ($t) => $t->km() ?? 0)), ''] : null, 'note' => null],
            ['title' => 'Completed trips by driver', 'rows' => $byDriver,
                'columns' => [['Driver', 'left'], ['Trips', 'right'], ['Km', 'right'], ['Back more than 2 hours late', 'right']], 'foot' => null, 'note' => null],
        ]];
    }

    private function fuel(array $f): array
    {
        $fills = FleetFuel::with('vehicle')->whereBetween('filled_on', $this->between($f))->get();
        $rows = $fills->groupBy('fleet_vehicle_id')->map(function ($set) {
            $v = $set->first()->vehicle;
            $litres = $set->sum(fn ($x) => (float) $x->litres);
            $kpl = WorkshopService::kmPerLitre($set);

            return [self::link($v), trim($v->make.' '.$v->model), $v->fuel_type->label(), $set->count(), number_format($litres, 1), self::money($set->sum(fn ($x) => (float) $x->amount)),
                $litres > 0 ? self::money($set->sum(fn ($x) => (float) $x->amount) / $litres) : '—', $kpl !== null ? number_format($kpl, 1) : '—'];
        })->sortBy(fn ($r) => $r[0]['text'])->values()->all();
        $litres = $fills->sum(fn ($x) => (float) $x->litres);
        $amount = $fills->sum(fn ($x) => (float) $x->amount);
        $byMonth = $fills->groupBy(fn ($x) => $x->filled_on->format('Y-m'))->sortKeys()
            ->map(fn ($set, $m) => [Carbon::parse($m.'-01')->format('F Y'), $set->count(), number_format($set->sum(fn ($x) => (float) $x->litres), 1), self::money($set->sum(fn ($x) => (float) $x->amount))])->values()->all();

        return ['tables' => [
            ['title' => 'By vehicle', 'rows' => $rows,
                'columns' => [['Plate', 'left'], ['Vehicle', 'left'], ['Fuel', 'left'], ['Fills', 'right'], ['Litres', 'right'], ['Amount (₦)', 'right'], ['₦ per litre', 'right'], ['Km per litre', 'right']],
                'foot' => $rows ? ['Total', '', '', $fills->count(), number_format($litres, 1), self::money($amount), $litres > 0 ? self::money($amount / $litres) : '—', ''] : null,
                'note' => 'Km per litre: from the odometer at the first fill to the last, over the litres bought after the first. Fills without a reading are left out of it.'],
            ['title' => 'By month', 'rows' => $byMonth, 'columns' => [['Month', 'left'], ['Fills', 'right'], ['Litres', 'right'], ['Amount (₦)', 'right']],
                'foot' => $byMonth ? ['Total', $fills->count(), number_format($litres, 1), self::money($amount)] : null, 'note' => null],
        ]];
    }

    private function maintenance(array $f): array
    {
        $jobs = FleetJob::with('vehicle')->whereBetween('opened_on', $this->between($f))->get();
        $byKind = collect(MaintenanceKind::cases())->map(fn ($k) => [$k->label(), ($set = $jobs->where('kind', $k))->count(), $set->where('status', 'open')->count(),
            self::money($set->sum(fn ($j) => (float) $j->cost))])->filter(fn ($r) => $r[1] > 0)->values()->all();
        $byVehicle = $jobs->groupBy('fleet_vehicle_id')->map(function ($set) {
            $v = $set->first()->vehicle;

            return [self::link($v), trim($v->make.' '.$v->model), $set->count(), $set->where('status', 'open')->count(), $set->where('off_road', true)->sum(fn ($j) => $j->days()),
                self::money($set->sum(fn ($j) => (float) $j->cost))];
        })->sortByDesc(fn ($r) => (float) str_replace(',', '', $r[5]))->values()->all();
        $open = FleetJob::open()->with('vehicle')->orderBy('opened_on')->get()
            ->map(fn ($j) => [$j->number, self::link($j->vehicle), $j->kind->label(), $j->workshop ?? '—', $j->opened_on->format('j M Y'), $j->days(), $j->off_road ? 'Yes' : 'No'])->all();
        $cost = self::money($jobs->sum(fn ($j) => (float) $j->cost));

        return ['tables' => [
            ['title' => 'By kind of job', 'rows' => $byKind, 'columns' => [['Kind', 'left'], ['Jobs', 'right'], ['Still open', 'right'], ['Cost (₦)', 'right']],
                'foot' => $byKind ? ['Total', $jobs->count(), $jobs->where('status', 'open')->count(), $cost] : null, 'note' => 'Cost is recorded when a job is closed.'],
            ['title' => 'By vehicle', 'rows' => $byVehicle,
                'columns' => [['Plate', 'left'], ['Vehicle', 'left'], ['Jobs', 'right'], ['Still open', 'right'], ['Days off the road', 'right'], ['Cost (₦)', 'right']],
                'foot' => $byVehicle ? ['Total', '', $jobs->count(), $jobs->where('status', 'open')->count(), $jobs->where('off_road', true)->sum(fn ($j) => $j->days()), $cost] : null, 'note' => 'Most costly first.'],
            ['title' => 'Jobs still open today', 'rows' => $open,
                'columns' => [['Job', 'left'], ['Plate', 'left'], ['Kind', 'left'], ['Workshop', 'left'], ['Opened', 'left'], ['Days', 'right'], ['Off the road', 'left']], 'foot' => null, 'note' => null],
        ]];
    }

    private function costs(array $f): array
    {
        $vehicles = FleetVehicle::query()->get()->keyBy('id');
        $fuel = FleetFuel::whereBetween('filled_on', $this->between($f))->get()->groupBy('fleet_vehicle_id');
        $jobs = FleetJob::whereBetween('opened_on', $this->between($f))->get()->groupBy('fleet_vehicle_id');
        $trips = TripRequest::where('status', TripStatus::Completed->value)->whereBetween('departs_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get()->groupBy('fleet_vehicle_id');
        $ids = $fuel->keys()->merge($jobs->keys())->merge($trips->keys())->filter()->unique();
        $totals = [0, 0.0, 0.0];
        $rows = $ids->map(function ($id) use ($vehicles, $fuel, $jobs, $trips, &$totals) {
            $v = $vehicles[$id];
            $km = ($trips[$id] ?? collect())->sum(fn ($t) => $t->km() ?? 0);
            $fc = ($fuel[$id] ?? collect())->sum(fn ($x) => (float) $x->amount);
            $mc = ($jobs[$id] ?? collect())->sum(fn ($j) => (float) $j->cost);
            $totals = [$totals[0] + $km, $totals[1] + $fc, $totals[2] + $mc];

            return [self::link($v), trim($v->make.' '.$v->model), self::km($km), self::money($fc), self::money($mc), self::money($fc + $mc), $km > 0 ? self::money(($fc + $mc) / $km) : '—', $fc + $mc];
        })->sortByDesc(fn ($r) => $r[7])->map(fn ($r) => array_slice($r, 0, 7))->values()->all();

        return ['tables' => [[
            'title' => 'By vehicle', 'rows' => $rows,
            'columns' => [['Plate', 'left'], ['Vehicle', 'left'], ['Km on trips', 'right'], ['Fuel (₦)', 'right'], ['Maintenance (₦)', 'right'], ['Total (₦)', 'right'], ['₦ per km', 'right']],
            'foot' => $rows ? ['Total', '', self::km($totals[0]), self::money($totals[1]), self::money($totals[2]), self::money($totals[1] + $totals[2]), $totals[0] > 0 ? self::money(($totals[1] + $totals[2]) / $totals[0]) : '—'] : null,
            'note' => 'Most costly first. Km on trips counts completed trips leaving in the period; driving not booked as a trip (an officer\'s official car) is not counted, so ₦ per km reads high for those.',
        ]]];
    }
}
