<?php

namespace Database\Seeders;

use App\Models\OutreachEvent;
use App\Models\RevenueCentre;
use App\Models\ServiceCase;
use App\Models\TinRegistration;
use App\Models\User;
use App\Services\TaxpayerServices\CaseService;
use App\Services\TaxpayerServices\RegistrationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample taxpayer service for the DEMO users: service desk cases over the last weeks at headquarters
 * and Funtua (answered at the desk, referred to tax officers and Revenue Accounting, resolved and
 * rated, one complaint overdue, one reopened); records of taxpayer registration on TMS at each stage
 * (two registered with their TINs, and one recorded after it was done on TMS, which adds the taxpayers
 * to the register); outreach activities.
 * Director, Taxpayer Service (manager): DEMO-0048; officer at headquarters: DEMO-0049; front desk
 * at Funtua: DEMO-0050. Cases are referred to DEMO-0046, DEMO-0047 (tax officers) and DEMO-0036.
 * All names, TINs, phone numbers and events are fictitious.
 */
class DemoTaxpayerServiceSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(CaseService $cases, RegistrationService $registrations): void
    {
        if (ServiceCase::exists() || TinRegistration::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $people = User::whereIn('staff_id', ['DEMO-0048', 'DEMO-0049', 'DEMO-0050', 'DEMO-0046', 'DEMO-0047', 'DEMO-0036'])->get()->keyBy('staff_id');
        $hq = RevenueCentre::where('code', 'PITD')->first();
        $funtua = RevenueCentre::where('code', 'ARO-FUN')->first();
        if ($people->count() < 6 || ! $hq || ! $funtua) {
            return;
        }
        [$director, $desk, $funDesk] = [$people['DEMO-0048'], $people['DEMO-0049'], $people['DEMO-0050']];
        [$taxHq, $taxFun, $accountant] = [$people['DEMO-0046'], $people['DEMO-0047'], $people['DEMO-0036']];

        // ---- Service desk cases ----
        $open = function (int $ago, ?RevenueCentre $office, string $channel, string $category, string $name, ?string $tin, ?string $phone, string $subject, string $details, User $by, array $extra = []) use ($cases) {
            return $this->at($ago, fn () => $cases->open([
                'revenue_centre_id' => $office?->id, 'received_at' => $this->now->subDays($ago)->setTime(10, 0)->toDateTimeString(), 'channel' => $channel, 'category' => $category,
                'contact_name' => $name, 'tin' => $tin, 'contact_phone' => $phone, 'subject' => $subject, 'details' => $details,
            ] + $extra, $by));
        };

        $c = $open(40, null, 'walk_in', 'enquiry', 'Bello Traders', null, '08000002001', 'How to get a TIN', 'Wants to register a new provisions shop and asked what is needed.', $desk,
            ['resolved_now' => 1, 'resolution' => 'Explained the TIN request: form, ID, CAC business name certificate and a utility bill. Gave the form.']);
        $this->at(40, fn () => $cases->close($c->fresh(), 5, 'Quick and clear.', $desk));

        $c = $open(35, null, 'phone', 'assessment', '', 'KT-1000002', null, 'Query on the best of judgement assessment', 'The company says the assessment is too high and asks how it was worked out.', $desk,
            ['assigned_to' => $taxHq->id]);
        $this->at(33, fn () => $cases->addNote($c->fresh(), 'reply', 'Called the accountant: explained the basis of the assessment and that an objection with audited accounts must reach us within 30 days of the notice.', $taxHq));
        $this->at(32, fn () => $cases->resolve($c->fresh(), 'Explained the assessment; the company will file an objection with its audited accounts.', $taxHq));
        $this->at(31, fn () => $cases->close($c->fresh(), 4, null, $desk));

        $c = $open(30, $funtua, 'walk_in', 'payment', '', 'KT-1000005', null, 'Payment not showing on our record', 'Paid direct assessment at the bank three weeks ago; the receipt is not on their record.', $funDesk);
        $this->at(29, fn () => $cases->assign($c->fresh(), $accountant, 'Please check the receipt against the bank statement and link it to the assessment.', $funDesk));
        $this->at(26, fn () => $cases->resolve($c->fresh(), 'The receipt was found on the bank statement and matched; it now shows against the assessment.', $accountant));
        $this->at(25, fn () => $cases->close($c->fresh(), 3, 'Took too long to sort out.', $funDesk));

        $open(22, null, 'email', 'complaint', '', 'KT-1000003', null, 'Letters about PAYE credits not answered', 'The school wrote twice about PAYE paid in error for a staff member who left, and has had no reply.', $desk,
            ['assigned_to' => $director->id]);

        $c = $open(18, null, 'letter', 'tcc', '', 'KT-1000008', null, 'When will our TCC be ready?', 'Asks about the tax clearance certificate applied for at the Personal Income Tax office.', $desk, ['assigned_to' => $taxHq->id]);
        $this->at(16, fn () => $cases->addNote($c->fresh(), 'note', 'There is an additional assessment under objection; the TCC waits for the objection.', $taxHq));
        $this->at(15, fn () => $cases->resolve($c->fresh(), 'Wrote to the hotel: the certificate waits for the decision on their objection to the additional assessment.', $taxHq));

        $c = $open(14, $funtua, 'phone', 'road_taxes', 'Ibrahim Sule', null, '08000002006', 'Vehicle licence renewal', 'Asked what is needed to renew a car licence and where to pay.', $funDesk,
            ['resolved_now' => 1, 'resolution' => 'Told him to bring the old licence and proof of ownership to the road taxes desk, and to pay at the bank or on the platform.']);
        $this->at(14, fn () => $cases->close($c->fresh(), 5, null, $funDesk));

        $open(12, null, 'social', 'refund', '', 'KT-1000001', null, 'Status of our withholding tax refund', 'Asked on WhatsApp when the refund claim will be paid.', $desk, ['assigned_to' => $taxHq->id]);

        $c = $open(9, null, 'walk_in', 'registration', 'Katsina Fresh Foods Ltd', null, '08000002008', 'TIN for a new company', 'Brought papers to register the company.', $desk,
            ['resolved_now' => 1, 'resolution' => 'Took the TIN request and gave the acknowledgment slip.']);
        $this->at(9, fn () => $cases->close($c->fresh(), 4, null, $desk));

        $open(7, $funtua, 'walk_in', 'complaint', 'Bakori Poultry Farm', null, '08000002009', 'Assessed while the farm was closed', 'Says the farm was closed for six months after a disease outbreak but the assessment covers the whole year.', $funDesk,
            ['assigned_to' => $taxFun->id]);

        $c = $open(5, null, 'phone', 'tcc', 'Sample Contractors Ltd', null, '08000002010', 'TCC needed for a tender', 'Needs a tax clearance certificate for a tender that closes in two days.', $desk, ['urgent' => 1]);
        $this->at(5, fn () => $cases->awaitTaxpayer($c->fresh(), 'Asked them to bring the last three years\' receipts to the Personal Income Tax office today.', $desk));
        $this->at(4, fn () => $cases->resolve($c->fresh(), 'They brought the receipts; the TCC application was received and marked urgent at the Personal Income Tax office.', $desk));
        $this->at(4, fn () => $cases->close($c->fresh(), 5, 'Thank you for the quick help.', $desk));

        $c = $open(3, null, 'website', 'enquiry', 'Grace Okafor', null, '08000002011', 'PAYE for domestic staff', 'Asks whether she must deduct PAYE for her driver and cook.', $desk);
        $this->at(2, fn () => $cases->addNote($c->fresh(), 'note', 'Checking the current guidance with the Personal Income Tax office.', $desk));

        $open(1, $funtua, 'walk_in', 'assessment', '', 'KT-1000006', null, 'Copy of the notice of assessment', 'Lost the notice of assessment and wants a copy.', $funDesk);

        $c = $open(25, null, 'phone', 'other', 'Abdul Rahman', null, '08000002013', 'Change of business address', 'Moved the shop and wants the address on his record changed.', $desk,
            ['resolved_now' => 1, 'resolution' => 'Told him to bring a letter and a utility bill for the new address.']);
        $this->at(24, fn () => $cases->close($c->fresh(), 2, 'Had to come twice.', $desk));
        $this->at(6, fn () => $cases->reopen($c->fresh(), 'He came back: the Personal Income Tax counter asked for a tenancy agreement as well.', $desk));
        $this->at(6, fn () => $cases->assign($c->fresh(), $taxHq, 'Please update the address with the letter and utility bill he brought, or say exactly what else is needed.', $desk));

        $open(0, null, 'walk_in', 'enquiry', 'Zainab Usman', null, '08000002014', 'Where to pay development levy', 'Asked where and how to pay the development levy.', $desk,
            ['resolved_now' => 1, 'resolution' => 'Explained payment at the collecting banks or on the payment platform, quoting her TIN.']);

        // ---- Taxpayer registration (done on TMS; the record and its TIN kept here) ----
        $reg = function (int $ago, ?RevenueCentre $office, RevenueCentre $taxOffice, string $type, string $name, ?string $rc, string $phone, string $address, string $nature, ?string $contact, User $by) use ($registrations) {
            return $this->at($ago, fn () => $registrations->receive([
                'revenue_centre_id' => $office?->id, 'received_on' => $this->now->subDays($ago)->toDateString(), 'tax_office_id' => $taxOffice->id, 'type' => $type, 'name' => $name,
                'rc_number' => $rc, 'phone' => $phone, 'email' => null, 'address' => $address, 'business_nature' => $nature, 'contact_person' => $contact,
            ], $by));
        };
        $all = fn (TinRegistration $r) => array_fill_keys(array_keys(TinRegistration::checksFor($r->type)), true);

        $r = $reg(20, null, $hq, 'business', 'Katsina Fresh Foods Ltd', 'RC-300001', '08000002008', 'Kofar Marusa, Katsina', 'Food processing', 'Nafisa Garba (manager)', $desk);
        $this->at(19, fn () => $registrations->saveChecks($r, $all($r), $desk));
        $this->at(19, fn () => $registrations->submit($r->fresh(), $desk));
        $this->at(16, fn () => $registrations->issue($r->fresh(), 'KT-2000001', $this->now->subDays(16)->toDateString(), $desk));

        $r = $reg(15, $funtua, $funtua, 'individual', 'Lawal Hamza (tailor)', null, '08000002021', 'Sabon Gari, Funtua', 'Tailoring', null, $funDesk);
        $this->at(15, fn () => $registrations->saveChecks($r, $all($r), $funDesk));
        $this->at(14, fn () => $registrations->submit($r->fresh(), $funDesk));
        $this->at(12, fn () => $registrations->issue($r->fresh(), 'KT-2000002', $this->now->subDays(12)->toDateString(), $funDesk));

        $r = $reg(9, null, $hq, 'mda', 'Katsina State Sample Agency', 'MDA-0042', '08000002022', 'Secretariat, Katsina', 'Government agency (employer)', 'Director of Administration', $desk);
        $this->at(9, fn () => $registrations->saveChecks($r, $all($r), $desk));
        $this->at(8, fn () => $registrations->submit($r->fresh(), $desk));

        $reg(8, $funtua, $funtua, 'business', 'Malumfashi Road Transport Ltd', 'RC-300007', '08000002027', 'Motor park, Funtua', 'Road transport', 'Sani Musa', $funDesk);

        $r = $reg(6, null, $hq, 'employer', 'Example Private Hospital', 'RC-300004', '08000002024', 'Daura Road, Katsina', 'Hospital', 'Dr. Ruth Danjuma', $desk);
        $this->at(6, fn () => $registrations->saveChecks($r, ['form' => true, 'identity' => true], $desk));
        $this->at(5, fn () => $registrations->query($r->fresh(), 'Bring the CAC certificate and a recent utility bill for the hospital\'s address.', $desk));

        $r = $reg(4, $funtua, $funtua, 'business', 'Funtua Grains Ventures (new branch)', null, '08000001004', 'Gusau Road, Funtua', 'Grain trading', null, $funDesk);
        $this->at(3, fn () => $registrations->reject($r->fresh(), 'Already registered as Funtua Grains Ventures (KT-1000005); gave the owner the TIN. A branch does not need its own TIN.', $funDesk));

        $reg(2, null, $hq, 'individual', 'Grace Okafor', null, '08000002011', 'GRA, Katsina', 'Employer of domestic staff', null, $desk);

        // Registered at the TMS desk and recorded afterwards with its TIN
        $this->at(3, fn () => $registrations->recordDone([
            'revenue_centre_id' => null, 'received_on' => $this->now->subDays(3)->toDateString(), 'tax_office_id' => $hq->id, 'type' => 'business', 'name' => 'Dutsin-Ma Agro Supplies Ltd',
            'rc_number' => 'RC-300009', 'phone' => '08000002029', 'email' => null, 'address' => 'Dutsin-Ma Road, Katsina', 'business_nature' => 'Farm inputs', 'contact_person' => 'Hadiza Bello',
        ], 'KT-2000003', $this->now->subDays(3)->toDateString(), $desk));

        // ---- Outreach ----
        foreach ([
            [60, 'PAYE workshop for employers', 'workshop', 'KTIRS conference hall, Katsina', 'Employers and their accountants', 85, null, 'Filing monthly PAYE schedules and the annual return due 31 January.'],
            [45, '"Tax and You" radio programme', 'broadcast', 'Sample FM, Katsina', 'General public', 20000, null, 'Phone-in on personal income tax and where to pay. Listeners estimated by the station.'],
            [33, 'Market sensitisation for traders', 'market', 'Funtua Central Market', 'Traders', 140, $funtua, 'Presumptive tax, getting a TIN, and paying only at banks.'],
            [20, 'School tax club launch', 'school', 'Sample Government Secondary School, Katsina', 'Students and teachers', 220, null, null],
            [10, 'Annual returns reminder campaign', 'online', 'Facebook, X and WhatsApp', 'Employers and the self-employed', 15000, null, 'Posts and short videos on filing by 31 January. Reach from the platforms\' figures.'],
            [4, 'Meeting with transport unions on vehicle papers', 'other', 'Funtua motor park', 'Transporters', 60, $funtua, 'Agreed a day each month for renewals at the motor park.'],
        ] as [$ago, $title, $kind, $place, $audience, $reached, $office, $notes]) {
            OutreachEvent::create([
                'title' => $title, 'kind' => $kind, 'held_on' => $this->now->subDays($ago)->toDateString(), 'place' => $place, 'audience' => $audience, 'attendance' => $reached,
                'revenue_centre_id' => $office?->id, 'notes' => $notes, 'created_by' => $office ? $funDesk->id : $desk->id,
            ]);
        }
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
