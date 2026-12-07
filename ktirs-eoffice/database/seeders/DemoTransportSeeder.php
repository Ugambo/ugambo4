<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\FleetDriver;
use App\Models\FleetVehicle;
use App\Models\TripRequest;
use App\Models\User;
use App\Services\Transport\FleetService;
use App\Services\Transport\TripService;
use App\Services\Transport\WorkshopService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample transport records for the DEMO users: eight vehicles (the EC's official car, pick-ups
 * for field operations and Funtua, a staff bus, pool cars, a motorcycle; one grounded, one in the
 * workshop, one disposed of, papers expiring and expired, a service due), three drivers (one
 * licence expiring soon), vehicle requests at each stage over the last five months with fuel and
 * maintenance. Head of Transport (manager): DEMO-0054; transport officer: DEMO-0055; drivers:
 * DEMO-0056 to DEMO-0058. Plates, chassis numbers, workshops and amounts are fictitious.
 */
class DemoTransportSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    /** @var array<int, int> vehicle id => odometer as the story goes */
    private array $odo = [];

    public function run(FleetService $fleet, TripService $trips, WorkshopService $workshop): void
    {
        if (FleetVehicle::exists() || TripRequest::exists() || FleetDriver::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $ids = ['DEMO-0001', 'DEMO-0010', 'DEMO-0011', 'DEMO-0012', 'DEMO-0013', 'DEMO-0014', 'DEMO-0015', 'DEMO-0016', 'DEMO-0017', 'DEMO-0019', 'DEMO-0040', 'DEMO-0041',
            'DEMO-0054', 'DEMO-0055', 'DEMO-0056', 'DEMO-0057', 'DEMO-0058'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        [$head, $officer, $ibrahim, $abdul, $sule] = [$p['DEMO-0054'], $p['DEMO-0055'], $p['DEMO-0056'], $p['DEMO-0057'], $p['DEMO-0058']];
        $fod = Directorate::where('abbreviation', 'FOD')->first();
        $funtua = Department::where('abbreviation', 'ARO-FUN')->first();
        $funEnf = Department::where('abbreviation', 'FUN-ENF')->first();
        $d = fn (int $days) => $this->now->addDays($days)->toDateString();

        // ---- Drivers ----
        $this->at(400, function () use ($fleet, $head, $ibrahim, $abdul, $sule, $d) {
            $fleet->addDriver(['user_id' => $ibrahim->id, 'licence_number' => 'KTS-DL-100231', 'licence_class' => 'E', 'licence_expires_on' => $d(640)], $head);
            $fleet->addDriver(['user_id' => $abdul->id, 'licence_number' => 'KTS-DL-100877', 'licence_class' => 'E', 'licence_expires_on' => $d(20), 'notes' => 'Also drives the staff bus.'], $head);
            $fleet->addDriver(['user_id' => $sule->id, 'licence_number' => 'KTS-DL-101504', 'licence_class' => 'E', 'licence_expires_on' => $d(410)], $head);
        });

        // ---- Vehicles ----
        $add = function (array $data) use ($fleet, $officer, $d) {
            $v = $this->at(400, fn () => $fleet->register($data + [
                'fuel_type' => 'petrol', 'insurance_expires_on' => $d(200), 'licence_expires_on' => $d(150), 'roadworthiness_expires_on' => $d(170),
            ], $officer));
            $this->odo[$v->id] = $v->odometer;

            return $v;
        };
        $ecCar = $add(['plate_number' => 'KTS 101 AA', 'kind' => 'suv', 'make' => 'Toyota', 'model' => 'Land Cruiser', 'year' => 2023, 'colour' => 'Black', 'seats' => 7,
            'chassis_number' => 'SAMPLE-LC-0001', 'engine_number' => 'SMP-1VD-0001', 'fuel_type' => 'diesel', 'acquired_on' => $d(-900), 'cost' => 145000000, 'odometer' => 38200,
            'next_service_km' => 45000, 'assigned_user_id' => $p['DEMO-0001']->id, 'driver_id' => $ibrahim->id]);
        $hilux = $add(['plate_number' => 'KTS 214 AB', 'kind' => 'pickup', 'make' => 'Toyota', 'model' => 'Hilux', 'year' => 2022, 'colour' => 'White', 'seats' => 5,
            'chassis_number' => 'SAMPLE-HX-0214', 'fuel_type' => 'diesel', 'acquired_on' => $d(-1200), 'cost' => 52000000, 'odometer' => 61400,
            'next_service_km' => 66000, 'directorate_id' => $fod->id, 'driver_id' => $abdul->id, 'insurance_expires_on' => $d(12)]);
        $bus = $add(['plate_number' => 'KTS 330 AC', 'kind' => 'bus', 'make' => 'Toyota', 'model' => 'Hiace', 'year' => 2021, 'colour' => 'White', 'seats' => 15,
            'chassis_number' => 'SAMPLE-HC-0330', 'acquired_on' => $d(-1500), 'cost' => 48000000, 'odometer' => 88900, 'next_service_km' => 93000, 'driver_id' => $sule->id,
            'notes' => 'Staff bus; also used for outreach and field visits.']);
        $corolla = $add(['plate_number' => 'KTS 412 AD', 'kind' => 'car', 'make' => 'Toyota', 'model' => 'Corolla', 'year' => 2020, 'colour' => 'Silver', 'seats' => 5,
            'acquired_on' => $d(-1800), 'cost' => 21000000, 'odometer' => 102300, 'next_service_km' => 105000, 'next_service_on' => $d(40)]);
        $peugeot = $add(['plate_number' => 'KTS 506 AE', 'kind' => 'car', 'make' => 'Peugeot', 'model' => '406', 'year' => 2012, 'colour' => 'Blue', 'seats' => 5,
            'acquired_on' => $d(-4300), 'cost' => 4200000, 'odometer' => 241000, 'roadworthiness_expires_on' => $d(-18)]);
        $funtuaHilux = $add(['plate_number' => 'KTS 618 AF', 'kind' => 'pickup', 'make' => 'Toyota', 'model' => 'Hilux', 'year' => 2019, 'colour' => 'White', 'seats' => 5,
            'fuel_type' => 'diesel', 'acquired_on' => $d(-2300), 'cost' => 31000000, 'odometer' => 154200, 'next_service_km' => 158000, 'department_id' => $funtua->id]);
        $bike = $add(['plate_number' => 'KTS 720 MC', 'kind' => 'motorcycle', 'make' => 'Honda', 'model' => 'CGL 125', 'year' => 2023, 'colour' => 'Red', 'seats' => 2,
            'acquired_on' => $d(-600), 'cost' => 1350000, 'odometer' => 9800, 'next_service_on' => $d(5), 'department_id' => $funEnf?->id, 'assigned_user_id' => $p['DEMO-0041']->id,
            'licence_expires_on' => $d(25)]);
        $oldNissan = $add(['plate_number' => 'KTS 809 AG', 'kind' => 'pickup', 'make' => 'Nissan', 'model' => 'Hardbody', 'year' => 2009, 'colour' => 'White', 'seats' => 5,
            'acquired_on' => $d(-5400), 'cost' => 3800000, 'odometer' => 318000]);

        // ---- Trips, fuel and maintenance, in the order they happened ----
        $trip = function (int $ago, User $who, string $to, string $why, int $hours, int $pax, ?User $approver, FleetVehicle $v, User $driver, ?int $km, ?string $names = null) use ($trips, $officer) {
            $t = $this->at($ago, fn () => $trips->request([
                'destination' => $to, 'purpose' => $why, 'departs_at' => now()->addDay()->setTime(8, 0)->toDateTimeString(),
                'returns_at' => now()->addDay()->setTime(8, 0)->addHours($hours)->toDateTimeString(), 'passengers' => $pax, 'passenger_names' => $names,
            ], $who));
            if ($approver) {
                $this->at($ago, fn () => $trips->approve($t, null, $approver));
            }
            $this->at($ago, fn () => $trips->allocate($t->fresh(), $v->fresh(), $driver, null, $officer));
            if ($km !== null) {
                $back = $t->departs_at->copy()->addHours($hours)->addMinutes(20);
                $this->at(max(0, $ago - (int) ceil(($hours + 24) / 24)), fn () => $trips->complete($t->fresh(), [
                    'odometer_out' => $this->odo[$v->id], 'odometer_in' => $this->odo[$v->id] + $km, 'returned_at' => $back->toDateTimeString(),
                ], $driver));
                $this->odo[$v->id] += $km;
            }

            return $t;
        };
        $fuel = function (int $ago, FleetVehicle $v, float $litres, int $extraKm = 0, ?User $driver = null, string $station = 'Sample Filling Station, IBB Way') use ($workshop, $officer) {
            $this->odo[$v->id] += $extraKm;
            $price = $v->fuel_type->value === 'diesel' ? 1250 : 980;
            $this->at($ago, fn () => $workshop->recordFuel([
                'fleet_vehicle_id' => $v->id, 'filled_on' => now()->toDateString(), 'litres' => $litres, 'amount' => round($litres * $price, 2), 'odometer' => $this->odo[$v->id],
                'station' => $station, 'receipt_no' => 'RCP-'.strtoupper(substr(md5($v->id.'-'.$ago), 0, 6)), 'driver_id' => $driver?->id,
            ], $officer));
        };

        // Five months ago
        $fuel(150, $ecCar, 70, 0, $ibrahim);
        $fuel(150, $hilux, 65, 0, $abdul);
        $fuel(150, $bus, 60, 0, $sule);
        $fuel(148, $corolla, 40);
        $trip(146, $p['DEMO-0011'], 'Funtua, Malumfashi and Bakori Area Revenue Offices', 'Quarterly review of collections with the Area Revenue Controllers.', 34, 2, $p['DEMO-0010'], $hilux, $abdul, 412);
        $fuel(144, $hilux, 60, 0, $abdul, 'Sample Filling Station, Funtua');
        $trip(140, $p['DEMO-0019'], 'Federal Inland Revenue Service, Kano office', 'Meeting on the sharing of withholding tax data.', 10, 1, null, $corolla, $sule, 336);
        $fuel(139, $corolla, 38);
        $this->at(130, fn () => $workshop->closeJob($workshop->openJob(['fleet_vehicle_id' => $bus->id, 'kind' => 'battery', 'description' => 'Bus will not start in the mornings; battery weak.',
            'workshop' => 'Sample Auto Electricals, Katsina', 'opened_on' => now()->toDateString(), 'odometer' => $this->odo[$bus->id], 'off_road' => false], $officer),
            ['closed_on' => now()->toDateString(), 'work_done' => 'Replaced the battery (100 Ah) and cleaned the terminals.', 'cost' => 145000, 'payment_ref' => 'PV/AGSD/2026/0311'], $officer));
        $trip(126, $p['DEMO-0014'], 'Daura and Mai\'Adua', 'Sensitisation on personal income tax for market associations.', 30, 6, $p['DEMO-0013'], $bus, $sule, 318,
            "Ibrahim Danjuma\nAisha Mohammed\nThree officers of the Daura Area Revenue Office");
        $fuel(124, $bus, 62, 0, $sule, 'Sample Filling Station, Daura');
        $fuel(120, $ecCar, 75, 690, $ibrahim);

        // Four months ago
        $fuel(118, $funtuaHilux, 60, 0);
        $trip(112, $p['DEMO-0041'], 'Funtua market and Gusau Road businesses', 'Enforcement visits to unregistered businesses with the Funtua team.', 8, 3, $p['DEMO-0040'], $funtuaHilux, $abdul, 96);
        $trip(105, $p['DEMO-0017'], 'Katsina State Ministry of Finance', 'Delivery of the quarterly returns and collection of signed vouchers.', 4, 1, $p['DEMO-0016'], $corolla, $sule, 18);
        $this->at(100, fn () => $workshop->closeJob($workshop->openJob(['fleet_vehicle_id' => $ecCar->id, 'kind' => 'service', 'description' => '40,000 km service.',
            'workshop' => 'Sample Motors (authorised dealer), Kano', 'opened_on' => now()->toDateString(), 'odometer' => $this->odo[$ecCar->id], 'off_road' => true], $officer),
            ['closed_on' => now()->toDateString(), 'work_done' => 'Engine oil and filters, brake pads (front), wheel alignment.', 'cost' => 385000, 'payment_ref' => 'PV/AGSD/2026/0402',
                'next_service_km' => $this->odo[$ecCar->id] + 10000, 'next_service_on' => now()->addMonths(6)->toDateString()], $officer));
        $fuel(97, $hilux, 66, 540, $abdul);
        $fuel(95, $bus, 58, 210, $sule);
        $this->at(90, fn () => $fleet->dispose($oldNissan, 'auction', now()->toDateString(), 'Approved for boarding by the Board of Survey (memo AGSD/BS/2026/04). Sold at public auction for ₦1,150,000 (receipt RCP-AUC-0091).', $head));

        // Three months ago
        $trip(84, $p['DEMO-0012'], 'Katsina Central Area Revenue Office', 'Spot check of revenue receipts and banking.', 6, 1, $p['DEMO-0010'], $hilux, $abdul, 42);
        $fuel(80, $corolla, 41, 610);
        $trip(76, $p['DEMO-0015'], 'Kaduna', 'Joint Tax Board training on PAYE reconciliation (3 days).', 74, 2, $p['DEMO-0013'], $corolla, $sule, 588);
        $fuel(72, $corolla, 39, 0, $sule, 'Sample Filling Station, Zaria');
        $fuel(70, $ecCar, 72, 820, $ibrahim);
        $this->at(66, fn () => $workshop->closeJob($workshop->openJob(['fleet_vehicle_id' => $hilux->id, 'kind' => 'tyres', 'description' => 'Rear tyres worn after the field season.',
            'workshop' => 'Sample Tyres, Kano Road', 'opened_on' => now()->toDateString(), 'odometer' => $this->odo[$hilux->id], 'off_road' => false], $officer),
            ['closed_on' => now()->toDateString(), 'work_done' => 'Four new tyres (265/65 R17), balancing.', 'cost' => 640000, 'payment_ref' => 'PV/AGSD/2026/0518'], $officer));

        // Two months ago
        $trip(58, $p['DEMO-0011'], 'Dutsin-Ma and Kankia Area Revenue Offices', 'Follow-up on the second-quarter returns.', 9, 2, $p['DEMO-0010'], $hilux, $abdul, 214);
        $fuel(56, $hilux, 64, 0, $abdul);
        $fuel(54, $funtuaHilux, 55, 380);
        $this->at(50, fn () => $workshop->closeJob($workshop->openJob(['fleet_vehicle_id' => $funtuaHilux->id, 'kind' => 'service', 'description' => 'Routine service.',
            'workshop' => 'Sample Mechanics, Funtua', 'opened_on' => now()->toDateString(), 'odometer' => $this->odo[$funtuaHilux->id], 'off_road' => true], $officer),
            ['closed_on' => now()->toDateString(), 'work_done' => 'Oil, filters, brake fluid.', 'cost' => 96000, 'payment_ref' => 'PV/AGSD/2026/0577',
                'next_service_km' => $this->odo[$funtuaHilux->id] + 5000], $officer));
        $trip(44, $p['DEMO-0014'], 'Malumfashi and Kafur', 'Outreach to employers on annual returns.', 10, 5, $p['DEMO-0013'], $bus, $sule, 276);
        $fuel(43, $bus, 61, 0, $sule, 'Sample Filling Station, Malumfashi');

        // Last month
        $fuel(35, $ecCar, 74, 760, $ibrahim);
        $trip(30, $p['DEMO-0019'], 'Abuja (Federal Ministry of Finance)', 'Presentation of the Service\'s revenue performance.', 50, 2, null, $corolla, $sule, 930);
        $fuel(28, $corolla, 42, 0, $sule, 'Sample Filling Station, Kaduna Road');
        $this->at(20, fn () => $fleet->ground($peugeot, 'Failed the roadworthiness test: brakes and suspension. Roadworthiness has expired. Awaiting a decision on repair or boarding.', $officer));
        $trip(16, $p['DEMO-0012'], 'Funtua Area Revenue Office', 'Delivery of receipt booklets and plate numbers to the office.', 8, 1, $p['DEMO-0010'], $hilux, $abdul, 190);
        $fuel(15, $hilux, 63, 0, $abdul);
        $fuel(12, $bus, 59, 240, $sule);

        // This week
        $this->at(5, function () use ($workshop, $officer, $funtuaHilux) {
            $workshop->openJob(['fleet_vehicle_id' => $funtuaHilux->id, 'kind' => 'repair', 'description' => 'Gearbox slipping into neutral on hills; clutch smells.',
                'workshop' => 'Sample Mechanics, Funtua', 'opened_on' => now()->toDateString(), 'odometer' => $this->odo[$funtuaHilux->id] + 140, 'off_road' => true], $officer);
        });
        $fuel(4, $ecCar, 70, 610, $ibrahim);
        // Should have been back two days ago, not closed yet
        $trip(4, $p['DEMO-0017'], 'Kano (Sample Printers Ltd)', 'Collect the printed tax clearance certificate forms.', 9, 1, $p['DEMO-0016'], $corolla, $sule, null);
        // Approved, allocated for tomorrow
        $this->at(0, function () use ($trips, $officer, $p, $bus, $abdul) {
            $t = $trips->request(['destination' => 'Kankara and Faskari', 'purpose' => 'Taxpayer enumeration in the two local government areas (with the PIT team).',
                'departs_at' => now()->addDay()->setTime(7, 30)->toDateTimeString(), 'returns_at' => now()->addDay()->setTime(18, 0)->toDateTimeString(), 'passengers' => 8,
                'passenger_names' => 'Personal Income Tax enumeration team (8)'], $p['DEMO-0014']);
            $trips->approve($t, 'Approved. Keep to the route given.', $p['DEMO-0013']);
            $trips->allocate($t->fresh(), $bus->fresh(), $abdul, 'Sule is on leave tomorrow; Abdulrahman drives the bus.', $officer);
            // Approved, waiting for a vehicle
            $t = $trips->request(['destination' => 'Katsina State House of Assembly', 'purpose' => 'Public hearing on the revenue law amendment.',
                'departs_at' => now()->addDays(2)->setTime(9, 0)->toDateTimeString(), 'returns_at' => now()->addDays(2)->setTime(15, 0)->toDateTimeString(), 'passengers' => 2], $p['DEMO-0015']);
            $trips->approve($t, null, $p['DEMO-0013']);
            // Waiting for approval
            $trips->request(['destination' => 'Mashi and Mai\'Adua Area Revenue Offices', 'purpose' => 'Inspection of the new area office premises.',
                'departs_at' => now()->addDays(3)->setTime(8, 0)->toDateTimeString(), 'returns_at' => now()->addDays(3)->setTime(17, 0)->toDateTimeString(), 'passengers' => 2], $p['DEMO-0012']);
            // Not approved, and cancelled
            $t = $trips->request(['destination' => 'Kano (shopping mall)', 'purpose' => 'Purchase of refreshments for the end-of-year get-together.',
                'departs_at' => now()->addDays(4)->setTime(10, 0)->toDateTimeString(), 'returns_at' => now()->addDays(4)->setTime(16, 0)->toDateTimeString(), 'passengers' => 2], $p['DEMO-0011']);
            $trips->reject($t, 'Not official duty for a pool vehicle. Use the imprest and a local supplier.', $p['DEMO-0010']);
            $t = $trips->request(['destination' => 'Daura Area Revenue Office', 'purpose' => 'Collection of the monthly returns.',
                'departs_at' => now()->addDays(5)->setTime(8, 0)->toDateTimeString(), 'returns_at' => now()->addDays(5)->setTime(14, 0)->toDateTimeString(), 'passengers' => 1], $p['DEMO-0041']);
            $trips->cancel($t, 'The Daura office will send the returns by e-mail.', $p['DEMO-0041']);
        });
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
