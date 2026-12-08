<?php

namespace Tests\Feature\RoadTax;

use App\Enums\CommissionStatus;
use App\Enums\OffenceStatus;
use App\Enums\PlateCategory;
use App\Enums\PlateStatus;
use App\Enums\Rank;
use App\Enums\RoadPaperKind;
use App\Models\AgentCommission;
use App\Models\Department;
use App\Models\OffenceTicket;
use App\Models\Plate;
use App\Models\RevenueCentre;
use App\Models\RoadAgent;
use App\Models\RoadFee;
use App\Models\RoadListItem;
use App\Models\RoadLodgement;
use App\Models\RoadPaper;
use App\Models\RoadTaxDay;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\OfficeNotice;
use App\Services\RoadTax\CollectionService;
use App\Services\RoadTax\PlateService;
use App\Services\RoadTax\RoadTaxService;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate A stands in for Road Taxes (its Director is the manager; its office at headquarters
 * is "RTD"). Directorate B runs an area office ("ARO-T") whose Controller is a head of unit;
 * Staff A works road taxes at headquarters, the field officer at the area office. Staff A2 has no
 * road taxes role.
 */
class RoadTaxTest extends DocumentTestCase
{
    private User $officer;

    private User $fieldOfficer;

    private User $controller;

    private RevenueCentre $hq;

    private RevenueCentre $area;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-06 09:00');
        config(['eoffice.road_taxes_department' => 'DIRA']);
        $this->hq = RevenueCentre::create(['code' => 'RTD', 'name' => 'Road Taxes (HQ)', 'directorate_id' => $this->a->id, 'is_active' => true]);
        $unit = Department::factory()->create(['directorate_id' => $this->b->id, 'name' => 'Test Area Office', 'abbreviation' => 'ARO-T']);
        $desk = Department::factory()->create(['directorate_id' => $this->b->id, 'name' => 'Test – Road Taxes', 'abbreviation' => 'T-RTX', 'parent_id' => $unit->id]);
        $this->area = RevenueCentre::create(['code' => 'ARO-T', 'name' => 'Test Area Revenue Office', 'directorate_id' => $this->b->id, 'department_id' => $unit->id, 'is_active' => true]);
        $this->controller = $this->userOfRank(Rank::HeadOfDepartment, ['name' => 'Area Controller', 'directorate_id' => $this->b->id, 'department_id' => $unit->id]);
        $unit->update(['head_user_id' => $this->controller->id]);
        $this->officer = $this->staffA->assignRole(Roles::ROAD_TAX_OFFICER);
        $this->fieldOfficer = $this->userOfRank(Rank::Staff, ['name' => 'Field Officer', 'directorate_id' => $this->b->id, 'department_id' => $desk->id])->assignRole(Roles::ROAD_TAX_OFFICER);

        foreach ([['registration', null, 15000, null], ['vehicle_licence', null, 3750, 12], ['vehicle_licence', 'commercial', 6000, 12], ['change_of_ownership', null, 7500, null],
            ['drivers_licence', null, 6000, 36], ['offence_expired_licence', null, 5000, null]] as [$item, $type, $amount, $months]) {
            RoadFee::create(['item' => $item, 'vehicle_type' => $type, 'amount' => $amount, 'validity_months' => $months]);
        }
    }

    private function stock(RevenueCentre $office, int $count = 5, string $category = 'private'): void
    {
        app(PlateService::class)->receiveBatch(['reference' => 'SIV/1', 'received_on' => '2026-12-01', 'category' => $category, 'prefix' => 'KTN', 'from' => 1, 'to' => 20, 'suffix' => $category === 'private' ? 'AA' : 'XA'], $this->dirA);
        app(PlateService::class)->sendToOffice(PlateCategory::from($category), $count, $office, $this->dirA);
    }

    private function register(array $overrides = [], ?User $by = null): Vehicle
    {
        return app(RoadTaxService::class)->registerVehicle(array_merge([
            'revenue_centre_id' => $this->hq->id, 'vehicle_type' => 'private_car', 'make' => 'Toyota', 'model' => 'Corolla', 'owner_name' => 'Musa Danladi', 'owner_phone' => '0800',
            'registered_on' => '2026-12-06', 'receipt_reference' => 'RRR-1', 'plate_number' => 'KTN 900 ZZ',
        ], $overrides), $by ?? $this->officer);
    }

    public function test_registration_takes_a_plate_from_the_office_stock_and_records_the_fees(): void
    {
        $this->stock($this->hq);
        $plate = Plate::where('revenue_centre_id', $this->hq->id)->orderBy('number')->first();
        $this->assertSame('KTN 001 AA', $plate->number);

        $this->actingAs($this->officer)->get(route('road-taxes.vehicles.create'))->assertOk()->assertSee('KTN 001 AA', false);
        $this->post(route('road-taxes.vehicles.store'), [
            'mode' => 'new', 'revenue_centre_id' => $this->hq->id, 'plate_id' => $plate->id, 'vehicle_type' => 'private_car', 'make' => 'Toyota', 'owner_name' => 'Musa Danladi',
            'registered_on' => '2026-12-06', 'receipt_reference' => 'RRR-100', 'with_licence' => 1, 'chassis_number' => 'CH-1',
        ])->assertRedirect();

        $vehicle = Vehicle::sole();
        $this->assertSame('KTN 001 AA', $vehicle->plate_number);
        $this->assertSame(PlateStatus::Issued, $plate->fresh()->status);
        $this->assertSame($vehicle->id, $plate->fresh()->vehicle_id);
        $papers = $vehicle->papers()->get()->keyBy(fn ($p) => $p->kind->value);
        $this->assertEquals(15000, $papers['registration']->amount);
        $this->assertEquals(3750, $papers['vehicle_licence']->amount);
        $this->assertSame('2027-12-05', $papers['vehicle_licence']->expires_on->toDateString());
        $this->assertMatchesRegularExpression('#^KTIRS/DIRA/REG/2026/\d+$#', $papers['registration']->number);
        $this->assertSame('valid', $vehicle->fresh()->paperState(RoadPaperKind::VehicleLicence));

        // The same plate cannot be used twice; the chassis number is unique
        $this->post(route('road-taxes.vehicles.store'), ['mode' => 'new', 'revenue_centre_id' => $this->hq->id, 'plate_id' => $plate->id, 'vehicle_type' => 'private_car', 'owner_name' => 'X', 'registered_on' => '2026-12-06', 'receipt_reference' => 'R'])
            ->assertSessionHasErrors('plate_id');
        $this->post(route('road-taxes.vehicles.store'), ['mode' => 'existing', 'revenue_centre_id' => $this->hq->id, 'plate_number' => 'ktn  1 bb', 'vehicle_type' => 'private_car', 'owner_name' => 'X', 'chassis_number' => 'CH-1'])
            ->assertSessionHasErrors('chassis_number');
        $this->get(route('road-taxes.vehicles.show', $vehicle))->assertOk()->assertSee('Musa Danladi');
    }

    public function test_officers_work_only_at_their_office_and_others_see_nothing(): void
    {
        $this->stock($this->area);
        $areaPlate = Plate::where('revenue_centre_id', $this->area->id)->first();
        // The HQ officer cannot record at the area office or use its plates
        $this->actingAs($this->officer)->post(route('road-taxes.vehicles.store'), ['mode' => 'new', 'revenue_centre_id' => $this->area->id, 'plate_number' => 'KTN 1 QQ', 'vehicle_type' => 'private_car', 'owner_name' => 'X', 'registered_on' => '2026-12-06', 'receipt_reference' => 'R'])
            ->assertForbidden();
        $this->post(route('road-taxes.vehicles.store'), ['mode' => 'new', 'revenue_centre_id' => $this->hq->id, 'plate_id' => $areaPlate->id, 'vehicle_type' => 'private_car', 'owner_name' => 'X', 'registered_on' => '2026-12-06', 'receipt_reference' => 'R'])
            ->assertSessionHasErrors('plate_id');

        $hqCar = $this->register();
        $areaCar = $this->register(['revenue_centre_id' => $this->area->id, 'plate_number' => null, 'plate_id' => $areaPlate->id], $this->fieldOfficer);
        $this->assertSame('KTN 001 AA', $areaCar->plate_number);
        $this->assertSame($this->area->id, $areaPlate->fresh()->vehicle?->revenue_centre_id);

        // The field officer and the area office's heads see only that office; the ED over Road Taxes sees all
        $this->actingAs($this->fieldOfficer)->get(route('road-taxes.vehicles.index'))->assertOk()->assertSee('KTN 001 AA')->assertDontSee('KTN 900 ZZ');
        $this->get(route('road-taxes.vehicles.show', $hqCar))->assertForbidden();
        $this->actingAs($this->dirB)->get(route('road-taxes.vehicles.show', $areaCar))->assertOk();
        $this->actingAs($this->ed)->get(route('road-taxes.vehicles.index'))->assertOk()->assertSee('KTN 900 ZZ')->assertSee('KTN 001 AA');
        $this->actingAs($this->staffA2)->get(route('road-taxes.vehicles.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Road taxes');
        $this->actingAs($this->dirA)->get(route('dashboard'))->assertOk()->assertSee('Road taxes')->assertSee('Collected this month');
    }

    public function test_renewal_change_of_ownership_and_cancellation(): void
    {
        $vehicle = $this->register();
        $this->actingAs($this->officer)->post(route('road-taxes.vehicles.papers', $vehicle), ['kind' => 'vehicle_licence', 'revenue_centre_id' => $this->hq->id, 'issued_on' => '2026-12-06', 'receipt_reference' => 'RRR-2'])
            ->assertSessionHasNoErrors();
        $this->post(route('road-taxes.vehicles.papers', $vehicle), ['kind' => 'change_of_ownership', 'revenue_centre_id' => $this->hq->id, 'issued_on' => '2026-12-06', 'receipt_reference' => 'RRR-3'])
            ->assertSessionHasErrors('new_owner_name');
        $this->post(route('road-taxes.vehicles.papers', $vehicle), ['kind' => 'change_of_ownership', 'revenue_centre_id' => $this->hq->id, 'issued_on' => '2026-12-06', 'receipt_reference' => 'RRR-3', 'new_owner_name' => 'Aminu Kabir'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Aminu Kabir', $vehicle->fresh()->owner_name);
        $coo = RoadPaper::where('kind', 'change_of_ownership')->sole();
        $this->assertSame('Musa Danladi', $coo->meta['previous_owner']['name']);
        $this->assertSame('Aminu Kabir', $coo->holder_name);
        // A future date is refused
        $this->post(route('road-taxes.vehicles.papers', $vehicle), ['kind' => 'roadworthiness', 'revenue_centre_id' => $this->hq->id, 'issued_on' => '2026-12-09', 'receipt_reference' => 'R', 'amount' => 4000])
            ->assertSessionHasErrors('issued_on');

        // The officer cancels on the same day; after that only the manager can
        $licence = RoadPaper::where('kind', 'vehicle_licence')->latest('id')->first();
        $this->post(route('road-taxes.papers.cancel', $licence), ['reason' => 'Wrong vehicle'])->assertSessionHasNoErrors();
        $this->assertNotNull($licence->fresh()->cancelled_at);
        $this->travelTo('2026-12-07 09:00');
        $this->post(route('road-taxes.papers.cancel', $coo), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('road-taxes.papers.cancel', $coo), ['reason' => 'Duplicate'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(15000, RoadPaper::standing()->sum('amount'), 0.001);

        // Drivers' licences are recorded for a person
        $this->actingAs($this->officer)->post(route('road-taxes.papers.person.store'), ['kind' => 'drivers_licence', 'revenue_centre_id' => $this->hq->id, 'holder_name' => 'Hauwa Garba', 'issued_on' => '2026-12-07', 'receipt_reference' => 'RRR-9'])
            ->assertRedirect();
        $dl = RoadPaper::where('kind', 'drivers_licence')->sole();
        $this->assertSame('2029-12-06', $dl->expires_on->toDateString());
        $this->get(route('road-taxes.papers.index', ['q' => 'Hauwa']))->assertOk()->assertSee($dl->number);
    }

    public function test_offences_fines_release_and_who_may_waive(): void
    {
        $this->register();
        $this->actingAs($this->officer)->post(route('road-taxes.offences.store'), ['revenue_centre_id' => $this->hq->id, 'offence_on' => '2026-12-06', 'location' => 'IBB Way', 'offence' => 'expired_licence',
            'plate_number' => 'ktn 900 zz', 'offender_name' => 'Musa Danladi', 'impounded' => 1])->assertRedirect();
        $ticket = OffenceTicket::sole();
        $this->assertEquals(5000, $ticket->fine);
        $this->assertNotNull($ticket->vehicle_id);
        $this->assertTrue($ticket->isHeld());
        $this->post(route('road-taxes.offences.release', $ticket), ['released_on' => '2026-12-06'])->assertSessionHasErrors('released_on');
        $this->post(route('road-taxes.offences.resolve', $ticket), ['status' => 'waived', 'note' => 'x'])->assertForbidden();
        $this->post(route('road-taxes.offences.pay', $ticket), ['paid_on' => '2026-12-06', 'receipt_reference' => 'RRR-7'])->assertSessionHasNoErrors();
        $this->post(route('road-taxes.offences.release', $ticket), ['released_on' => '2026-12-06'])->assertSessionHasNoErrors();
        $this->assertFalse($ticket->fresh()->isHeld());
        $this->get(route('road-taxes.offences.show', $ticket))->assertOk()->assertSee('Released');

        // No fine in the schedule: the officer must enter one. The area head may send a ticket to court; the manager may waive.
        $this->actingAs($this->fieldOfficer)->post(route('road-taxes.offences.store'), ['revenue_centre_id' => $this->area->id, 'offence_on' => '2026-12-06', 'location' => 'Park', 'offence' => 'no_plate', 'offender_name' => 'Rider'])
            ->assertSessionHasErrors('fine');
        $this->post(route('road-taxes.offences.store'), ['revenue_centre_id' => $this->area->id, 'offence_on' => '2026-12-06', 'location' => 'Park', 'offence' => 'no_plate', 'offender_name' => 'Rider', 'fine' => 20000])->assertRedirect();
        $areaTicket = OffenceTicket::latest('id')->first();
        $this->actingAs($this->controller)->post(route('road-taxes.offences.resolve', $areaTicket), ['status' => 'court', 'note' => 'Mobile court'])->assertSessionHasNoErrors();
        $this->assertSame(OffenceStatus::Court, $areaTicket->fresh()->status);
        $this->actingAs($this->dirA)->post(route('road-taxes.offences.resolve', $areaTicket), ['status' => 'waived', 'note' => 'x'])->assertSessionHasErrors('status');
    }

    public function test_banking_is_matched_to_collections_and_differences_are_explained(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-01 09:00');
        $this->register(['registered_on' => '2026-12-01']);   // ₦15,000 collected at headquarters on 1 Dec
        $this->travelTo('2026-12-06 09:00');
        $service = app(CollectionService::class);
        $this->assertSame(-15000.0, $service->days(null, '2026-12-01', '2026-12-01')->sole()['variance']);

        $this->actingAs($this->officer)->post(route('road-taxes.collections.lodgements.store'), ['revenue_centre_id' => $this->hq->id, 'collection_date' => '2026-12-01', 'banked_on' => '2026-12-02', 'bank' => 'Bank', 'reference' => 'T1', 'amount' => 14000])
            ->assertSessionHasNoErrors();
        $this->post(route('road-taxes.collections.lodgements.store'), ['revenue_centre_id' => $this->hq->id, 'collection_date' => '2026-12-01', 'banked_on' => '2026-12-02', 'bank' => 'Bank', 'reference' => 'T1', 'amount' => 1000])
            ->assertSessionHasErrors('reference');
        $this->post(route('road-taxes.collections.lodgements.store'), ['revenue_centre_id' => $this->hq->id, 'collection_date' => '2026-12-03', 'banked_on' => '2026-12-02', 'bank' => 'Bank', 'reference' => 'T2', 'amount' => 1000])
            ->assertSessionHasErrors('banked_on');
        $this->assertCount(1, $service->unexplained());

        // Reminders: the officer and the Director over the office hear of it; nobody else
        $this->artisan('roadtax:reminders')->assertSuccessful();
        Notification::assertSentTo($this->officer, OfficeNotice::class);
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        Notification::assertNotSentTo($this->staffA2, OfficeNotice::class);

        $this->post(route('road-taxes.collections.explain'), ['revenue_centre_id' => $this->hq->id, 'day' => '2026-12-01', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('road-taxes.collections.explain'), ['revenue_centre_id' => $this->hq->id, 'day' => '2026-12-01', 'note' => 'Counterfeit note'])->assertSessionHasNoErrors();
        $this->assertSame(0, $service->unexplained()->count());
        $this->assertEquals(-1000, RoadTaxDay::sole()->banked - RoadTaxDay::sole()->collected);
        $this->get(route('road-taxes.collections.index', ['from' => '2026-12-01']))->assertOk()->assertSee('Counterfeit note');
    }

    public function test_papers_import_is_all_or_nothing_and_adds_missing_vehicles(): void
    {
        $this->register();
        $header = "number,kind,plate_number,holder_name,holder_phone,issued_on,expires_on,amount,receipt_reference,office_code,agent_code,vehicle_type,make,model\n";
        $bad = $header."P-1,vehicle_licence,KTN 900 ZZ,Musa Danladi,,2026-12-05,,,RRR-1,RTD,,,,\n"
            ."P-2,vehicle_licence,KTN 555 QQ,New Owner,,32/13/2026,,,RRR-2,RTD,,,,\n"
            ."P-3,drivers_licence,,Someone,,2026-12-05,,,RRR-3,ARO-T,,,,\n";
        $this->actingAs($this->officer)->post(route('road-taxes.papers.import.store'), ['file' => UploadedFile::fake()->createWithContent('p.csv', $bad)])
            ->assertOk()->assertSee('issued_on must be a date')->assertSee('KTN 555 QQ is not on the register')->assertSee('you do not work on road taxes at office ARO-T');
        $this->assertSame(0, RoadPaper::where('source', 'import')->count());

        $good = $header."P-1,vehicle_licence,KTN 900 ZZ,Musa Danladi,,2026-12-05,,,RRR-1,RTD,,,,\n"
            ."P-2,registration,ktn 555 qq,New Owner,0801,05/12/2026,,20000,RRR-2,RTD,,commercial,Toyota,Hiace\n"
            ."P-3,drivers_licence,,Someone,,2026-12-05,,,RRR-3,RTD,,,,\n";
        $this->post(route('road-taxes.papers.import.store'), ['file' => UploadedFile::fake()->createWithContent('p.csv', $good)])->assertRedirect(route('road-taxes.papers.index'));
        $this->assertSame(3, RoadPaper::where('source', 'import')->count());
        $added = Vehicle::where('plate_number', 'KTN 555 QQ')->sole();
        $this->assertSame('New Owner', $added->owner_name);
        $this->assertEquals(20000, RoadPaper::where('number', 'P-2')->sole()->amount);
        $this->assertEquals(3750, RoadPaper::where('number', 'P-1')->sole()->amount);
        // The same numbers again are refused
        $this->post(route('road-taxes.papers.import.store'), ['file' => UploadedFile::fake()->createWithContent('p.csv', $good)])->assertOk()->assertSee('already recorded');
        $this->get(route('road-taxes.papers.template'))->assertOk();
        $this->get(route('road-taxes.papers.import'))->assertOk()->assertSee('agent_code');
        $this->get(route('road-taxes.collections.import'))->assertOk();
    }

    public function test_lodgements_import(): void
    {
        $csv = "office_code,collection_date,banked_on,bank,reference,amount,agent_code\nRTD,2026-12-01,2026-12-02,Bank,T-1,\"15,000.00\",\nRTD,2026-12-02,2026-12-01,Bank,T-2,100,\n";
        $this->actingAs($this->officer)->post(route('road-taxes.collections.import.store'), ['file' => UploadedFile::fake()->createWithContent('l.csv', $csv)])->assertOk()->assertSee('banked_on is before collection_date');
        $this->assertSame(0, RoadLodgement::count());
        $csv = "office_code,collection_date,banked_on,bank,reference,amount,agent_code\nRTD,2026-12-01,2026-12-02,Bank,T-1,\"15,000.00\",\n";
        $this->post(route('road-taxes.collections.import.store'), ['file' => UploadedFile::fake()->createWithContent('l.csv', $csv)])->assertRedirect();
        $this->assertEquals(15000, RoadLodgement::sole()->amount);
        $this->assertSame('import', RoadLodgement::sole()->source);
    }

    public function test_plates_stock_commission_and_reports(): void
    {
        Notification::fake();
        $this->actingAs($this->officer)->post(route('road-taxes.plates.receive'), ['reference' => 'S', 'received_on' => '2026-12-01', 'category' => 'private', 'prefix' => 'KTN', 'from' => 1, 'to' => 3])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('road-taxes.plates.receive'), ['reference' => 'SIV/9', 'received_on' => '2026-12-01', 'category' => 'private', 'prefix' => 'ktn', 'from' => 1, 'to' => 30, 'suffix' => 'aa'])->assertSessionHasNoErrors();
        $this->post(route('road-taxes.plates.receive'), ['reference' => 'SIV/9', 'received_on' => '2026-12-01', 'category' => 'private', 'prefix' => 'KTN', 'from' => 30, 'to' => 31, 'suffix' => 'AA'])->assertSessionHasErrors('from');
        $this->post(route('road-taxes.plates.send'), ['category' => 'private', 'quantity' => 40, 'revenue_centre_id' => $this->hq->id])->assertSessionHasErrors('quantity');
        $this->post(route('road-taxes.plates.send'), ['category' => 'private', 'quantity' => 10, 'revenue_centre_id' => $this->hq->id])->assertSessionHasNoErrors();
        $this->assertSame(['KTN 001 AA', 'KTN 010 AA'], [Plate::where('revenue_centre_id', $this->hq->id)->min('number'), Plate::where('revenue_centre_id', $this->hq->id)->max('number')]);
        $plate = Plate::where('revenue_centre_id', $this->hq->id)->orderByDesc('number')->first();
        $this->actingAs($this->officer)->post(route('road-taxes.plates.write-off', $plate), ['status' => 'damaged', 'note' => 'Bent'])->assertSessionHasNoErrors();
        $this->get(route('road-taxes.plates.index', ['q' => 'KTN 010']))->assertOk()->assertSee('Bent');

        // An agent's papers earn commission, approved by the manager and paid by Finance & Accounts
        $this->actingAs($this->dirA)->post(route('road-taxes.agents.store'), ['code' => 'ag-1', 'name' => 'Agent One', 'revenue_centre_id' => $this->hq->id, 'commission_rate' => 5])->assertSessionHasNoErrors();
        $agent = RoadAgent::sole();
        $this->assertSame('AG-1', $agent->code);
        $this->register(['road_agent_id' => $agent->id]);
        $this->post(route('road-taxes.commission.generate'), ['month' => '2026-12'])->assertRedirect();
        $statement = AgentCommission::sole();
        $this->assertEquals(750, $statement->amount);
        $accounts = $this->userOfRank(Rank::Staff, ['name' => 'Accounts', 'directorate_id' => $this->b->id])->assignRole(Roles::ACCOUNTS);
        $this->post(route('road-taxes.commission.approve', $statement))->assertSessionHasNoErrors();
        Notification::assertSentTo($accounts, OfficeNotice::class);
        $this->post(route('road-taxes.commission.paid', $statement), ['paid_on' => '2026-12-06', 'payment_reference' => 'PV-1'])->assertForbidden();
        $this->actingAs($accounts)->get(route('road-taxes.agents.index'))->assertOk()->assertSee('Agent One');
        $this->post(route('road-taxes.commission.paid', $statement), ['paid_on' => '2026-12-06', 'payment_reference' => 'PV-1'])->assertSessionHasNoErrors();
        $this->assertSame(CommissionStatus::Paid, $statement->fresh()->status);

        // Every report renders and exports
        $this->actingAs($this->dirA);
        foreach (['collections', 'banking', 'plates', 'expiring', 'offences', 'agents'] as $report) {
            $this->get(route('road-taxes.reports', $report))->assertOk();
            $this->get(route('road-taxes.reports', ['report' => $report, 'export' => 'csv']))->assertOk();
        }
        $this->get(route('road-taxes.reports', ['report' => 'collections', 'export' => 'pdf']))->assertOk();
        $this->get(route('road-taxes.reports', 'plates'))->assertSee('Headquarters')->assertSee('Road Taxes (HQ)');
        $this->actingAs($this->controller)->get(route('road-taxes.reports', ['report' => 'collections', 'office' => $this->hq->id]))->assertForbidden();
    }

    public function test_expiring_report_lists_vehicles_whose_licence_is_due(): void
    {
        $this->travelTo('2025-12-20 09:00');
        $vehicle = $this->register(['registered_on' => '2025-12-20', 'with_licence' => 1]);   // licence to 19 Dec 2026
        $this->travelTo('2026-12-06 09:00');
        $this->assertSame('expiring', $vehicle->fresh()->paperState(RoadPaperKind::VehicleLicence));
        $this->actingAs($this->dirA)->get(route('road-taxes.reports', 'expiring'))->assertOk()->assertSee('KTN 900 ZZ')->assertSee('19 Dec 2026');
        $this->get(route('road-taxes.vehicles.index', ['licence' => 'expiring']))->assertSee('KTN 900 ZZ');
        $this->get(route('road-taxes.vehicles.index', ['licence' => 'expired']))->assertDontSee('KTN 900 ZZ');
        $this->get(route('road-taxes.fees.index'))->assertOk()->assertSee('Fine: Expired vehicle licence');
    }

    public function test_managers_keep_the_lists_of_papers_offences_and_kinds_of_vehicle(): void
    {
        // Officers read the lists but do not change them
        $this->actingAs($this->officer)->get(route('road-taxes.lists.index'))->assertOk()->assertSee('Vehicle licence');
        $this->post(route('road-taxes.lists.store'), ['list' => 'paper', 'label' => 'Tinted glass permit'])->assertForbidden();

        // The manager adds a paper with its fee; it is offered on the vehicle page and numbered with its short code
        $this->actingAs($this->dirA)->post(route('road-taxes.lists.store'), ['list' => 'paper', 'label' => 'Tinted glass permit', 'has_expiry' => 1, 'amount' => 20000, 'validity_months' => 12])
            ->assertRedirect(route('road-taxes.lists.index', ['list' => 'paper']));
        $permit = RoadListItem::where('code', 'tinted_glass_permit')->sole();
        $this->assertSame('TGP', $permit->short_code);
        $this->assertFalse($permit->is_builtin);
        $this->assertEquals(20000, RoadFee::where('item', 'tinted_glass_permit')->sole()->amount);
        $this->post(route('road-taxes.lists.store'), ['list' => 'paper', 'label' => 'tinted glass permit'])->assertSessionHasErrors('label');

        $car = $this->register();
        $this->actingAs($this->officer)->get(route('road-taxes.vehicles.show', $car))->assertSee('Tinted glass permit');
        $this->post(route('road-taxes.vehicles.papers', $car), ['kind' => 'tinted_glass_permit', 'revenue_centre_id' => $this->hq->id, 'issued_on' => '2026-12-06', 'receipt_reference' => 'RRR-9'])
            ->assertSessionHasNoErrors();
        $paper = RoadPaper::where('kind', 'tinted_glass_permit')->sole();
        $this->assertMatchesRegularExpression('#^KTIRS/DIRA/TGP/2026/\d+$#', $paper->number);
        $this->assertEquals(20000, $paper->amount);
        $this->assertSame('2027-12-05', $paper->expires_on->toDateString());
        $this->assertSame('Tinted glass permit', $paper->kind->label());
        $this->assertSame('valid', $car->fresh()->paperState('tinted_glass_permit'));

        // Renamed, the paper already issued shows the new name; switched off, it is no longer offered but still reads
        $this->actingAs($this->dirA)->put(route('road-taxes.lists.update', $permit), ['label' => 'Tinted glass licence', 'short_code' => '', 'sort_order' => 5])->assertSessionHasNoErrors();
        $this->assertSame('Tinted glass licence', $paper->fresh()->kind->label());
        $this->assertSame('TGP', $permit->fresh()->short_code);
        $this->assertFalse($permit->fresh()->is_active);
        $this->actingAs($this->officer)->post(route('road-taxes.vehicles.papers', $car), ['kind' => 'tinted_glass_permit', 'revenue_centre_id' => $this->hq->id, 'issued_on' => '2026-12-06', 'receipt_reference' => 'RRR-10'])
            ->assertSessionHasErrors('kind');
        $this->get(route('road-taxes.vehicles.show', $car))->assertSee('Tinted glass licence');

        // Built-in entries and entries in use cannot be removed; registration cannot be switched off
        $registration = RoadListItem::where('list', 'paper')->where('code', 'registration')->sole();
        $this->actingAs($this->dirA)->delete(route('road-taxes.lists.destroy', $registration))->assertSessionHasErrors('entry');
        $this->delete(route('road-taxes.lists.destroy', $permit))->assertSessionHasErrors('entry');
        $this->put(route('road-taxes.lists.update', $registration), ['label' => 'Vehicle registration'])->assertSessionHasErrors('is_active');
        $this->assertTrue($registration->fresh()->is_active);

        // A new offence is booked with its fine; a new kind of vehicle takes its plate category
        $this->post(route('road-taxes.lists.store'), ['list' => 'offence', 'label' => 'Overloading', 'amount' => 25000])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('road-taxes.offences.store'), ['revenue_centre_id' => $this->hq->id, 'offence_on' => '2026-12-06', 'location' => 'IBB Way',
            'offence' => 'overloading', 'offender_name' => 'Driver'])->assertSessionHasNoErrors();
        $ticket = OffenceTicket::sole();
        $this->assertEquals(25000, $ticket->fine);
        $this->assertSame('Overloading', $ticket->offence->label());

        $this->actingAs($this->dirA)->post(route('road-taxes.lists.store'), ['list' => 'vehicle_type', 'label' => 'Tanker', 'plate_category' => 'commercial'])->assertSessionHasNoErrors();
        $this->assertSame(PlateCategory::Commercial, RoadListItem::vehicleType('tanker')->plateCategory());
        $this->get(route('road-taxes.vehicles.create'))->assertSee('Tanker');

        // An unused entry added here can be removed, with its fee
        $this->post(route('road-taxes.lists.store'), ['list' => 'paper', 'label' => 'Trial permit', 'amount' => 100])->assertSessionHasNoErrors();
        $trial = RoadListItem::where('code', 'trial_permit')->sole();
        $this->delete(route('road-taxes.lists.destroy', $trial))->assertSessionHasNoErrors();
        $this->assertModelMissing($trial);
        $this->assertFalse(RoadFee::where('item', 'trial_permit')->exists());

        // The reports count the new entries by their names
        $this->get(route('road-taxes.reports', ['report' => 'collections', 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertSee('Tinted glass licence');
        $this->get(route('road-taxes.reports', ['report' => 'offences', 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertSee('Overloading');
    }
}
