<?php

namespace Database\Seeders;

use App\Enums\OffenceStatus;
use App\Enums\PlateCategory;
use App\Enums\PlateStatus;
use App\Enums\RoadOffence;
use App\Enums\RoadPaperKind;
use App\Enums\VehicleType;
use App\Models\AgentCommission;
use App\Models\Plate;
use App\Models\RevenueCentre;
use App\Models\RoadAgent;
use App\Models\RoadFee;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RoadTax\CollectionService;
use App\Services\RoadTax\PlateService;
use App\Services\RoadTax\RoadTaxService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample Road Taxes work for the DEMO users: a fee schedule, plates received from the Store
 * and sent to the headquarters office and Funtua, vehicles registered and renewed over the
 * last months, licences expired and expiring, drivers' licences, offences, lodgements with
 * one difference explained and one not, agents and their commission.
 * Director RTD: DEMO-0043; officers: DEMO-0044 (headquarters), DEMO-0045 (Funtua).
 * All owners, plates, amounts and references are fictitious, and so is the fee schedule.
 */
class DemoRoadTaxSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    private int $receipt = 4100;

    public function run(RoadTaxService $roadTax, PlateService $plates, CollectionService $collections): void
    {
        if (Vehicle::exists() || RoadFee::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $director = User::where('staff_id', 'DEMO-0043')->first();
        $hqOfficer = User::where('staff_id', 'DEMO-0044')->first();
        $funOfficer = User::where('staff_id', 'DEMO-0045')->first();
        $controller = User::where('staff_id', 'DEMO-0040')->first();
        $hq = RevenueCentre::where('code', 'RTD')->first();
        $funtua = RevenueCentre::where('code', 'ARO-FUN')->first();
        if (! $director || ! $hqOfficer || ! $funOfficer || ! $hq || ! $funtua) {
            return;
        }

        // ---- Fee schedule (sample amounts: enter the approved schedule) ----
        foreach ([
            ['registration', null, 15000, null], ['registration', 'commercial', 20000, null], ['registration', 'motorcycle', 5000, null], ['registration', 'tricycle', 7000, null], ['registration', 'truck', 30000, null],
            ['vehicle_licence', null, 3750, 12], ['vehicle_licence', 'commercial', 6000, 12], ['vehicle_licence', 'bus', 7500, 12], ['vehicle_licence', 'truck', 10000, 12], ['vehicle_licence', 'motorcycle', 1500, 12], ['vehicle_licence', 'tricycle', 2500, 12],
            ['roadworthiness', null, 4000, 12], ['hackney_permit', null, 5000, 12], ['change_of_ownership', null, 7500, null], ['proof_of_ownership', null, 2000, null],
            ['learners_permit', null, 3000, 3], ['drivers_licence', null, 6000, 36],
            ['offence_no_licence', null, 10000, null], ['offence_expired_licence', null, 5000, null], ['offence_no_roadworthiness', null, 5000, null], ['offence_no_hackney_permit', null, 7500, null],
            ['offence_no_plate', null, 20000, null], ['offence_unregistered', null, 25000, null], ['offence_no_drivers_licence', null, 10000, null],
        ] as [$item, $type, $amount, $months]) {
            RoadFee::create(['item' => $item, 'vehicle_type' => $type, 'amount' => $amount, 'validity_months' => $months]);
        }

        // ---- Plates from the Store, sent to the two offices ----
        $this->at(120, function () use ($plates, $director, $hq, $funtua) {
            $plates->receiveBatch(['reference' => 'SIV/2026/0312', 'received_on' => today()->toDateString(), 'category' => 'private', 'prefix' => 'KTN', 'from' => 1, 'to' => 300, 'suffix' => 'AA'], $director);
            $plates->receiveBatch(['reference' => 'SIV/2026/0313', 'received_on' => today()->toDateString(), 'category' => 'commercial', 'prefix' => 'KTN', 'from' => 1, 'to' => 150, 'suffix' => 'XA'], $director);
            $plates->receiveBatch(['reference' => 'SIV/2026/0314', 'received_on' => today()->toDateString(), 'category' => 'motorcycle', 'prefix' => 'KTN', 'from' => 1, 'to' => 200, 'suffix' => 'MA'], $director);
            $plates->sendToOffice(PlateCategory::Private, 80, $hq, $director);
            $plates->sendToOffice(PlateCategory::Commercial, 40, $hq, $director);
            $plates->sendToOffice(PlateCategory::Motorcycle, 60, $hq, $director);
            $plates->sendToOffice(PlateCategory::Private, 30, $funtua, $director);
            $plates->sendToOffice(PlateCategory::Commercial, 20, $funtua, $director);
            $plates->sendToOffice(PlateCategory::Motorcycle, 22, $funtua, $director);
        });

        // ---- Agents ----
        $agentFun = RoadAgent::create(['code' => 'AG-FUN-01', 'name' => 'Lawal Sani Ventures', 'phone' => '08000004101', 'revenue_centre_id' => $funtua->id, 'commission_rate' => 5, 'is_active' => true]);
        $agentHq = RoadAgent::create(['code' => 'AG-HQ-01', 'name' => 'Hassana Yusuf', 'phone' => '08000004102', 'revenue_centre_id' => $hq->id, 'commission_rate' => 4, 'is_active' => true]);
        RoadAgent::create(['code' => 'AG-HQ-02', 'name' => 'Bello Motor Park Agents', 'phone' => '08000004103', 'revenue_centre_id' => $hq->id, 'commission_rate' => 4, 'is_active' => false]);

        // ---- New registrations over the last 100 days, with their first licence ----
        $owners = ['Musa Danladi', 'Hafsat Sani', 'Yahaya Bello', 'Rukayya Adamu', 'Tijjani Garba', 'Salamatu Lawal', 'Nasir Abdullahi', 'Hadiza Umar', 'Bashir Yakubu', 'Fatima Kabir',
            'Aliyu Dahiru', 'Zainab Ibrahim', 'Umar Faruk Transport', 'Maryam Shehu', 'Kabir Haruna', 'Asma\'u Bala', 'Sulaiman Tanko', 'Jummai Ahmed', 'Danjuma Motors Ltd', 'Habiba Aminu'];
        $makes = [['Toyota', 'Corolla'], ['Honda', 'Accord'], ['Toyota', 'Hiace'], ['Bajaj', 'Boxer'], ['TVS', 'King'], ['Peugeot', '406'], ['Volkswagen', 'Golf'], ['Toyota', 'Camry'], ['Nissan', 'Primera'], ['Mercedes-Benz', '911']];
        $types = [VehicleType::PrivateCar, VehicleType::PrivateCar, VehicleType::Bus, VehicleType::Motorcycle, VehicleType::Tricycle, VehicleType::Commercial, VehicleType::PrivateCar, VehicleType::PrivateCar, VehicleType::Commercial, VehicleType::Truck];
        $colours = ['White', 'Silver', 'Black', 'Red', 'Blue', 'Green', 'Grey'];
        $registered = [];
        foreach ($owners as $i => $owner) {
            $atFuntua = $i % 3 === 1;
            $type = $types[$i % count($types)];
            [$make, $model] = $makes[$i % count($makes)];
            $daysAgo = 100 - $i * 5;
            $office = $atFuntua ? $funtua : $hq;
            $officer = $atFuntua ? $funOfficer : $hqOfficer;
            $registered[] = $this->at($daysAgo, function () use ($roadTax, $type, $make, $model, $owner, $office, $officer, $colours, $i, $atFuntua, $agentFun, $agentHq) {
                $plate = Plate::inStock()->where('revenue_centre_id', $office->id)->where('category', PlateCategory::forVehicle($type)->value)->orderBy('number')->first();

                return $roadTax->registerVehicle([
                    'revenue_centre_id' => $office->id, 'plate_id' => $plate?->id, 'plate_number' => $plate ? null : 'KTN '.(700 + $i).' ZZ', 'vehicle_type' => $type->value,
                    'make' => $make, 'model' => $model, 'colour' => $colours[$i % count($colours)], 'year' => 2012 + ($i % 12),
                    'chassis_number' => sprintf('DEMO%013d', 5000 + $i), 'engine_number' => sprintf('ENG-%06d', 9100 + $i),
                    'owner_name' => $owner, 'owner_phone' => '0800000'.(5000 + $i), 'owner_address' => $atFuntua ? 'Funtua' : 'Katsina',
                    'registered_on' => today()->toDateString(), 'receipt_reference' => $this->ref(), 'road_agent_id' => $i % 4 === 0 ? ($atFuntua ? $agentFun->id : $agentHq->id) : null,
                    'with_licence' => true,
                ], $officer);
            });
        }

        // ---- Vehicles registered before: licences valid, expiring and expired ----
        $older = [
            ['KTN 412 AB', VehicleType::PrivateCar, 'Toyota', 'Corolla', 'Abdulrahman Isa', 350, $hq],   // expires in about 15 days
            ['KTN 518 AB', VehicleType::Commercial, 'Toyota', 'Hilux', 'Na\'ima Transport Co.', 340, $hq], // expires in about 25 days
            ['KTN 233 CB', VehicleType::PrivateCar, 'Honda', 'Civic', 'Ibrahim Saminu', 400, $hq],        // expired
            ['KTN 090 DB', VehicleType::Bus, 'Toyota', 'Coaster', 'Katsina Line Motors', 420, $funtua],    // expired
            ['KTN 777 EB', VehicleType::Motorcycle, 'Honda', 'CG125', 'Sani Mairiga', 355, $funtua],      // expires in about 10 days
            ['KTN 301 FB', VehicleType::Tricycle, 'Bajaj', 'RE', 'Ladi Abubakar', 200, $funtua],         // valid
            ['KTN 645 GB', VehicleType::PrivateCar, 'Kia', 'Rio', 'Ahmad Sulaiman', 150, $hq],            // valid
            ['KTN 822 HB', VehicleType::Truck, 'MAN', 'Diesel', 'Gidan Mai Haulage', 380, $hq],          // expired
        ];
        $existing = [];
        foreach ($older as $k => [$plate, $type, $make, $model, $owner, $licenceDaysAgo, $office]) {
            $officer = $office->is($funtua) ? $funOfficer : $hqOfficer;
            $vehicle = $this->at(110, fn () => $roadTax->addExistingVehicle([
                'revenue_centre_id' => $office->id, 'plate_number' => $plate, 'vehicle_type' => $type->value, 'make' => $make, 'model' => $model,
                'owner_name' => $owner, 'owner_phone' => '0800000'.(6000 + $k), 'registered_on' => $this->now->subYears(3 + $k % 4)->toDateString(),
            ], $officer));
            $this->at($licenceDaysAgo, fn () => $roadTax->issuePaper($vehicle, RoadPaperKind::VehicleLicence, [
                'revenue_centre_id' => $office->id, 'issued_on' => today()->toDateString(), 'receipt_reference' => $this->ref(), 'note' => 'Recorded from the old register.',
            ], $officer));
            $existing[$plate] = $vehicle;
        }
        // Two of the older vehicles renewed in time, one with its roadworthiness and hackney permit
        $this->at(8, fn () => $roadTax->issuePaper($existing['KTN 645 GB'], RoadPaperKind::Roadworthiness, ['revenue_centre_id' => $hq->id, 'issued_on' => today()->toDateString(), 'receipt_reference' => $this->ref()], $hqOfficer));
        $this->at(6, function () use ($roadTax, $existing, $funtua, $funOfficer, $agentFun) {
            foreach ([RoadPaperKind::Roadworthiness, RoadPaperKind::HackneyPermit] as $kind) {
                $roadTax->issuePaper($existing['KTN 301 FB'], $kind, ['revenue_centre_id' => $funtua->id, 'issued_on' => today()->toDateString(), 'receipt_reference' => $this->ref(), 'road_agent_id' => $agentFun->id], $funOfficer);
            }
        });
        // A change of ownership
        $this->at(12, fn () => $roadTax->issuePaper($registered[1], RoadPaperKind::ChangeOfOwnership, [
            'revenue_centre_id' => $hq->id, 'issued_on' => today()->toDateString(), 'receipt_reference' => $this->ref(),
            'new_owner_name' => 'Aminu Kabir Lawal', 'new_owner_phone' => '08000007001', 'new_owner_address' => 'GRA, Katsina',
        ], $hqOfficer));

        // ---- Drivers' licences and learners' permits ----
        foreach ([[40, 'drivers_licence', 'Shamsuddeen Ali', $hq], [33, 'learners_permit', 'Aisha Tukur', $hq], [21, 'drivers_licence', 'Yakubu Dan Asabe', $funtua], [9, 'drivers_licence', 'Hauwa Garba', $hq], [3, 'learners_permit', 'Musa Ibrahim', $funtua]] as $j => [$ago, $kind, $holder, $office]) {
            $this->at($ago, fn () => $roadTax->issuePaper(null, RoadPaperKind::from($kind), [
                'revenue_centre_id' => $office->id, 'holder_name' => $holder, 'holder_phone' => '0800000'.(7100 + $j), 'issued_on' => today()->toDateString(),
                'receipt_reference' => $this->ref(), 'road_agent_id' => $office->is($funtua) ? $agentFun->id : null,
            ], $office->is($funtua) ? $funOfficer : $hqOfficer));
        }

        // A paper recorded in error, cancelled the same day
        $this->at(15, function () use ($roadTax, $registered, $hq, $hqOfficer) {
            $paper = $roadTax->issuePaper($registered[7], RoadPaperKind::ProofOfOwnership, ['revenue_centre_id' => $hq->id, 'issued_on' => today()->toDateString(), 'receipt_reference' => $this->ref()], $hqOfficer);
            $roadTax->cancelPaper($paper, 'Recorded against the wrong vehicle.', $hqOfficer);
        });

        // ---- Offences ----
        $paid = $this->at(30, fn () => $roadTax->book(['revenue_centre_id' => $hq->id, 'offence_on' => today()->toDateString(), 'location' => 'IBB Way, Katsina', 'offence' => RoadOffence::ExpiredLicence->value,
            'plate_number' => 'KTN 233 CB', 'offender_name' => 'Ibrahim Saminu', 'offender_phone' => '08000006002'], $hqOfficer));
        $this->at(29, fn () => $roadTax->payFine($paid, ['paid_on' => today()->toDateString(), 'receipt_reference' => $this->ref()], $hqOfficer));
        $this->at(4, fn () => $roadTax->book(['revenue_centre_id' => $funtua->id, 'offence_on' => today()->toDateString(), 'location' => 'Funtua central motor park', 'offence' => RoadOffence::ExpiredLicence->value,
            'plate_number' => 'KTN 090 DB', 'offender_name' => 'Driver of Katsina Line Motors', 'impounded' => true, 'note' => 'Bus held at the Funtua office yard.'], $funOfficer));
        $waived = $this->at(18, fn () => $roadTax->book(['revenue_centre_id' => $hq->id, 'offence_on' => today()->toDateString(), 'location' => 'Kofar Kaura, Katsina', 'offence' => RoadOffence::NoRoadworthiness->value,
            'plate_number' => 'KTN 645 GB', 'offender_name' => 'Ahmad Sulaiman'], $hqOfficer));
        $this->at(8, fn () => $roadTax->resolveOffence($waived, OffenceStatus::Waived, 'The certificate was issued the day before; the owner had not collected it.', $director));
        $court = $this->at(25, fn () => $roadTax->book(['revenue_centre_id' => $funtua->id, 'offence_on' => today()->toDateString(), 'location' => 'Zaria Road, Funtua', 'offence' => RoadOffence::NoPlate->value,
            'offender_name' => 'Unknown rider', 'note' => 'Motorcycle without plates; rider gave no address.'], $funOfficer));
        $this->at(20, fn () => $roadTax->resolveOffence($court, OffenceStatus::Court, 'Referred to the mobile court sitting at Funtua.', $controller ?? $director));
        $this->at(2, fn () => $roadTax->book(['revenue_centre_id' => $hq->id, 'offence_on' => today()->toDateString(), 'location' => 'Kiddies Roundabout, Katsina', 'offence' => RoadOffence::NoDriversLicence->value,
            'plate_number' => 'KTN 822 HB', 'offender_name' => 'Driver of Gidan Mai Haulage'], $hqOfficer));

        // A damaged plate at Funtua
        $this->at(50, function () use ($plates, $funtua, $funOfficer) {
            $plate = Plate::inStock()->where('revenue_centre_id', $funtua->id)->orderByDesc('number')->first();
            $plate && $plates->writeOff($plate, PlateStatus::Damaged, 'Bent in transit; returned to the Store.', $funOfficer);
        });

        // ---- Lodgements: each day banked the next day, except two days short at Funtua (one explained) ----
        $days = $collections->days(null, $this->now->subDays(110)->toDateString(), $this->now->subDays(2)->toDateString());
        $shortExplained = null;
        $shortOpen = null;
        foreach ($days->sortBy('day') as $d) {
            $amount = $d['collected'];
            $ago = (int) $this->now->startOfDay()->diffInDays(CarbonImmutable::parse($d['day']), true);
            if ($d['office'] === $funtua->id && $ago >= 20 && $ago <= 30 && ! $shortExplained) {
                $amount -= 2000;
                $shortExplained = $d['day'];
            } elseif ($d['office'] === $funtua->id && $ago >= 3 && $ago < 20 && ! $shortOpen) {
                $amount -= 5000;
                $shortOpen = $d['day'];
            }
            $officer = $d['office'] === $funtua->id ? $funOfficer : $hqOfficer;
            $this->at(max(0, $ago - 1), fn () => $collections->recordLodgement([
                'revenue_centre_id' => $d['office'], 'collection_date' => $d['day'], 'banked_on' => today()->toDateString(),
                'bank' => $d['office'] === $funtua->id ? 'Sample Bank, Funtua' : 'Sample Bank, Katsina', 'reference' => 'TLR-'.str_replace('-', '', $d['day']).'-'.$d['office'], 'amount' => $amount,
            ], $officer));
        }
        if ($shortExplained && $controller) {
            $this->at(10, fn () => $collections->explain($funtua->id, $shortExplained, 'Two thousand naira counterfeit note found at the bank; the officer has refunded it (see memo).', $controller));
        }

        // ---- Commission: last month approved (Finance & Accounts to pay), this month in draft ----
        $this->at(0, function () use ($collections, $director) {
            $last = today()->subMonthNoOverflow()->format('Y-m');
            $collections->generateCommission($last, $director);
            AgentCommission::where('month', $last)->where('status', 'draft')->get()->each(fn ($s) => $collections->approveCommission($s, $director));
            $collections->generateCommission(today()->format('Y-m'), $director);
        });
    }

    private function ref(): string
    {
        return 'RRR-'.str_pad((string) $this->receipt++, 8, '0', STR_PAD_LEFT);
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
