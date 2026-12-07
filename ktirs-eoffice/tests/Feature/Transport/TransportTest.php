<?php

namespace Tests\Feature\Transport;

use App\Enums\FleetStatus;
use App\Enums\Rank;
use App\Enums\TripStatus;
use App\Models\FleetDriver;
use App\Models\FleetFuel;
use App\Models\FleetJob;
use App\Models\FleetVehicle;
use App\Models\TripRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Transport\WorkshopService;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate B stands in for Administration (Transport): its Director is the transport manager and
 * Staff B a transport officer; two members of staff in B are drivers. Staff A (on HOD A's unit) asks
 * for vehicles, approved by HOD A; Staff A2 (no unit) is approved by Director A; Directors need no
 * approval.
 */
class TransportTest extends DocumentTestCase
{
    private User $officer;

    private User $auditor;

    private User $driver1;

    private User $driver2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.transport_department' => 'DIRB', 'eoffice.transport_unit' => 'NONE']);
        $this->officer = $this->staffB->assignRole(Roles::TRANSPORT_OFFICER);
        $this->auditor = $this->userOfRank(Rank::Staff, ['name' => 'Auditor'])->assignRole(Roles::AUDITOR);
        $this->driver1 = $this->userOfRank(Rank::Staff, ['name' => 'Driver One', 'directorate_id' => $this->b->id]);
        $this->driver2 = $this->userOfRank(Rank::Staff, ['name' => 'Driver Two', 'directorate_id' => $this->b->id]);
        foreach ([[$this->driver1, '2028-01-01'], [$this->driver2, '2026-12-01']] as [$d, $until]) {
            $this->actingAs($this->dirB)->post(route('transport.drivers.store'), ['user_id' => $d->id, 'licence_number' => 'dl-'.$d->id, 'licence_expires_on' => $until])
                ->assertSessionHasNoErrors();
        }
    }

    private function vehicle(array $overrides = []): FleetVehicle
    {
        $this->actingAs($this->officer)->post(route('transport.fleet.store'), array_merge([
            'plate_number' => 'kts 101 aa', 'kind' => 'pickup', 'make' => 'Toyota', 'model' => 'Hilux', 'fuel_type' => 'diesel', 'seats' => 5, 'odometer' => 10000,
            'insurance_expires_on' => '2027-06-30', 'licence_expires_on' => '2027-06-30', 'roadworthiness_expires_on' => '2027-06-30',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return FleetVehicle::latest('id')->first();
    }

    private function ask(User $who, array $overrides = []): TripRequest
    {
        $this->actingAs($who)->post(route('transport.trips.store'), array_merge([
            'destination' => 'Funtua', 'purpose' => 'Review of returns', 'departs_at' => '2026-12-08 08:00', 'returns_at' => '2026-12-08 17:00', 'passengers' => 2,
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return TripRequest::latest('id')->first();
    }

    public function test_a_request_is_approved_allocated_and_closed(): void
    {
        Notification::fake();
        $car = $this->vehicle();
        $this->assertStringStartsWith('KTIRS/DIRB/FLT/2026/', $car->fleet_no);
        $this->assertSame('KTS 101 AA', $car->plate_number);

        // Staff A's head of unit approves; the form says so beforehand
        $this->actingAs($this->staffA)->get(route('transport.trips.create'))->assertOk()->assertSee('HOD A');
        $trip = $this->ask($this->staffA);
        $this->assertStringStartsWith('KTIRS/DIRB/TRP/2026/', $trip->number);
        $this->assertSame(TripStatus::PendingApproval, $trip->status);
        $this->assertSame($this->hodA->id, $trip->approver_id);
        Notification::assertSentTo($this->hodA, OfficeNotice::class);

        // Staff A2 (no unit) goes to Director A; a Director needs no approval
        $this->assertSame($this->dirA->id, $this->ask($this->staffA2)->approver_id);
        $own = $this->ask($this->dirA);
        $this->assertSame(TripStatus::Approved, $own->status);
        Notification::assertSentTo($this->officer, OfficeNotice::class);

        // Who sees what: a colleague not, the officer and auditors all, the requester's heads theirs
        $this->actingAs($this->staffA2)->get(route('transport.trips.show', $trip))->assertForbidden();
        $this->actingAs($this->dirB)->get(route('transport.trips.show', $trip))->assertOk();
        $this->actingAs($this->auditor)->get(route('transport.trips.show', $trip))->assertOk()->assertDontSee('Allocate a vehicle');
        $this->actingAs($this->dirA)->get(route('transport.trips.index', ['status' => 'unit']))->assertOk()->assertSee($trip->number);

        // Only the approver (or the Director over them) decides; not the requester
        $this->actingAs($this->staffA)->post(route('transport.trips.approve', $trip))->assertForbidden();
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $trip), ['fleet_vehicle_id' => $car->id, 'driver_id' => $this->driver1->id])
            ->assertSessionHasErrors('fleet_vehicle_id');
        $this->actingAs($this->hodA)->get(route('transport.trips.index'))->assertOk()->assertSee($trip->number);
        $this->actingAs($this->hodA)->post(route('transport.trips.approve', $trip), ['note' => 'Go ahead'])->assertSessionHasNoErrors();
        $this->assertSame(TripStatus::Approved, $trip->fresh()->status);

        // Allocation: not by the requester; a driver whose licence has expired is refused
        $this->actingAs($this->staffA)->post(route('transport.trips.allocate', $trip), ['fleet_vehicle_id' => $car->id, 'driver_id' => $this->driver1->id])->assertForbidden();
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $trip), ['fleet_vehicle_id' => $car->id, 'driver_id' => $this->driver2->id])
            ->assertSessionHasErrors('driver_id');
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $trip), ['fleet_vehicle_id' => $car->id, 'driver_id' => $this->staffA2->id])
            ->assertSessionHasErrors('driver_id');
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $trip), ['fleet_vehicle_id' => $car->id, 'driver_id' => $this->driver1->id])
            ->assertSessionHasNoErrors();
        $trip->refresh();
        $this->assertSame(TripStatus::Allocated, $trip->status);
        Notification::assertSentTo($this->driver1, OfficeNotice::class);

        // The same vehicle or driver cannot be on two trips at once
        $this->actingAs($this->officer)->get(route('transport.trips.show', $own))->assertOk()->assertSee('on '.$trip->number);
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $own), ['fleet_vehicle_id' => $car->id, 'driver_id' => $this->driver1->id])
            ->assertSessionHasErrors('fleet_vehicle_id');
        $bus = $this->vehicle(['plate_number' => 'KTS 330 AC', 'kind' => 'bus', 'seats' => 15]);
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $own), ['fleet_vehicle_id' => $bus->id, 'driver_id' => $this->driver1->id])
            ->assertSessionHasErrors('driver_id');

        // A vehicle with expired papers cannot go out
        $old = $this->vehicle(['plate_number' => 'KTS 506 AE', 'kind' => 'car', 'insurance_expires_on' => '2026-11-30']);
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $own), ['fleet_vehicle_id' => $old->id, 'driver_id' => $this->driver1->id])
            ->assertSessionHasErrors('fleet_vehicle_id');

        // The trip authority, for the officer, the requester and the driver only
        $this->actingAs($this->staffA)->get(route('transport.trips.authority', $trip))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->driver1)->get(route('transport.trips.authority', $trip))->assertOk();
        $this->actingAs($this->hodA)->get(route('transport.trips.authority', $trip))->assertForbidden();

        // The driver closes it; readings must make sense; the vehicle's odometer moves on
        $this->travelTo('2026-12-08 18:00');
        $this->actingAs($this->staffA)->post(route('transport.trips.complete', $trip), ['odometer_out' => 10000, 'odometer_in' => 10180, 'returned_at' => '2026-12-08 17:30'])->assertForbidden();
        $this->actingAs($this->driver1)->post(route('transport.trips.complete', $trip), ['odometer_out' => 10000, 'odometer_in' => 9990, 'returned_at' => '2026-12-08 17:30'])
            ->assertSessionHasErrors('odometer_in');
        $this->actingAs($this->driver1)->post(route('transport.trips.complete', $trip), ['odometer_out' => 10000, 'odometer_in' => 10180, 'returned_at' => '2026-12-09 17:30'])
            ->assertSessionHasErrors('returned_at');
        $this->actingAs($this->driver1)->post(route('transport.trips.complete', $trip), ['odometer_out' => 10000, 'odometer_in' => 10180, 'returned_at' => '2026-12-08 17:30'])
            ->assertSessionHasNoErrors();
        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $this->assertSame(180, $trip->fresh()->km());
        $this->assertSame(10180, $car->fresh()->odometer);

        // The others: not approved, and withdrawn by the requester
        $other = TripRequest::where('requester_id', $this->staffA2->id)->first();
        $this->actingAs($this->dirA)->post(route('transport.trips.reject', $other), ['reason' => 'Not official'])->assertSessionHasNoErrors();
        $this->assertSame(TripStatus::Rejected, $other->fresh()->status);
        $this->actingAs($this->dirA)->post(route('transport.trips.cancel', $own), ['reason' => 'Meeting moved'])->assertSessionHasNoErrors();
        $this->assertSame(TripStatus::Cancelled, $own->fresh()->status);
        $this->actingAs($this->staffA)->post(route('transport.trips.cancel', $trip), ['reason' => 'x'])->assertSessionHasErrors('reason');
    }

    public function test_the_fleet_its_papers_workshop_and_fuel(): void
    {
        $this->actingAs($this->staffA)->get(route('transport.fleet.index'))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('transport.fleet.create'))->assertForbidden();
        $car = $this->vehicle(['next_service_km' => 15000]);
        $this->actingAs($this->officer)->post(route('transport.fleet.store'), ['plate_number' => 'KTS  101 AA', 'kind' => 'car', 'make' => 'Kia', 'fuel_type' => 'petrol', 'odometer' => 0])
            ->assertSessionHasErrors('plate_number');
        $this->actingAs($this->auditor)->get(route('transport.fleet.index'))->assertOk()->assertSee('KTS 101 AA');
        $this->actingAs($this->auditor)->get(route('transport.fleet.show', $car))->assertOk()->assertDontSee('Dispose of');

        // Attached to a unit with a regular driver; papers renewed; the history keeps each step
        $this->actingAs($this->officer)->post(route('transport.fleet.attach', $car), ['department_id' => $this->deptA->id, 'driver_id' => $this->staffA->id])->assertSessionHasErrors('driver_id');
        $this->actingAs($this->officer)->post(route('transport.fleet.attach', $car), ['department_id' => $this->deptA->id, 'driver_id' => $this->driver1->id])->assertSessionHasNoErrors();
        $car->refresh();
        $this->assertSame([$this->a->id, $this->deptA->id, $this->driver1->id], [$car->directorate_id, $car->department_id, $car->driver_id]);
        $this->actingAs($this->officer)->post(route('transport.fleet.papers', $car), ['paper' => 'insurance_expires_on', 'expires_on' => '2026-12-01'])->assertSessionHasErrors('expires_on');
        $this->actingAs($this->officer)->post(route('transport.fleet.papers', $car), ['paper' => 'insurance_expires_on', 'expires_on' => '2027-12-31', 'note' => 'Policy SAMPLE-123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-12-31', $car->fresh()->insurance_expires_on->toDateString());
        $this->assertSame(['registered', 'attached', 'papers'], $car->events()->pluck('action')->all());

        // An off-road job puts it in the workshop; closing it puts it back and sets the next service
        $this->actingAs($this->officer)->post(route('transport.jobs.store'), [
            'fleet_vehicle_id' => $car->id, 'kind' => 'service', 'description' => '15,000 km service', 'opened_on' => '2026-12-07', 'odometer' => 14900, 'off_road' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $job = FleetJob::latest('id')->first();
        $this->assertStringStartsWith('KTIRS/DIRB/JOB/2026/', $job->number);
        $this->assertSame(FleetStatus::UnderRepair, $car->fresh()->status);
        $this->assertSame(14900, $car->fresh()->odometer);
        $this->actingAs($this->auditor)->get(route('transport.jobs.show', $job))->assertOk()->assertDontSee('Close the job');
        $this->actingAs($this->officer)->post(route('transport.jobs.close', $job), [
            'closed_on' => '2026-12-07', 'work_done' => 'Oil and filters', 'cost' => 85000, 'next_service_km' => 19900, 'next_service_on' => '2027-06-07',
        ])->assertSessionHasNoErrors();
        $car->refresh();
        $this->assertSame(FleetStatus::Active, $car->status);
        $this->assertSame(19900, $car->next_service_km);
        $this->assertFalse($car->serviceDue());

        // Fuel: readings cannot go backwards; km per litre from the readings
        foreach ([['2026-12-01', 50, 15000], ['2026-12-04', 40, 15400], ['2026-12-07', 40, 15800]] as [$on, $litres, $km]) {
            $this->actingAs($this->officer)->post(route('transport.fuel.store'), ['fleet_vehicle_id' => $car->id, 'filled_on' => $on, 'litres' => $litres, 'amount' => $litres * 1250, 'odometer' => $km])
                ->assertSessionHasNoErrors();
        }
        $this->actingAs($this->officer)->post(route('transport.fuel.store'), ['fleet_vehicle_id' => $car->id, 'filled_on' => '2026-12-07', 'litres' => 10, 'amount' => 12500, 'odometer' => 15500])
            ->assertSessionHasErrors('odometer');
        $this->assertSame(10.0, WorkshopService::kmPerLitre($car->fuel()->get()));
        $this->assertSame(15800, $car->fresh()->odometer);
        $this->actingAs($this->auditor)->get(route('transport.fuel.index'))->assertOk()->assertDontSee('Record fuel');

        // Only a manager deletes a fuel entry and disposes of a vehicle
        $fill = FleetFuel::latest('id')->first();
        $this->actingAs($this->officer)->delete(route('transport.fuel.destroy', $fill), ['reason' => 'Entered twice'])->assertForbidden();
        $this->actingAs($this->dirB)->delete(route('transport.fuel.destroy', $fill), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();
        $this->assertSame(2, $car->fuel()->count());

        // Grounded and back; disposed of by the manager
        $this->actingAs($this->officer)->post(route('transport.fleet.status', $car), ['action' => 'ground'])->assertSessionHasErrors('note');
        $this->actingAs($this->officer)->post(route('transport.fleet.status', $car), ['action' => 'ground', 'note' => 'Brakes'])->assertSessionHasNoErrors();
        $this->assertSame(FleetStatus::Grounded, $car->fresh()->status);
        $this->actingAs($this->officer)->post(route('transport.fleet.dispose', $car), ['method' => 'auction', 'disposed_on' => '2026-12-07', 'disposal_note' => 'Board of survey'])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('transport.fleet.dispose', $car), ['method' => 'auction', 'disposed_on' => '2026-12-07', 'disposal_note' => 'Board of survey memo 4'])
            ->assertSessionHasNoErrors();
        $this->assertSame(FleetStatus::Disposed, $car->fresh()->status);
        $this->assertNull($car->fresh()->driver_id);

        // Drivers: kept by the manager
        $this->actingAs($this->officer)->post(route('transport.drivers.store'), ['user_id' => $this->staffA->id, 'licence_number' => 'X1', 'licence_expires_on' => '2028-01-01'])->assertForbidden();
        $this->actingAs($this->auditor)->get(route('transport.drivers.index'))->assertOk()->assertSee('Driver One')->assertDontSee('Add a driver');
        $driver = FleetDriver::where('user_id', $this->driver2->id)->first();
        $this->actingAs($this->dirB)->put(route('transport.drivers.update', $driver), ['licence_number' => 'DL-2', 'licence_expires_on' => '2029-01-01', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('current', $driver->fresh()->licenceState());
    }

    public function test_reports_dashboard_and_reminders(): void
    {
        Notification::fake();
        $car = $this->vehicle(['insurance_expires_on' => '2026-12-21', 'next_service_km' => 10200]);
        $trip = $this->ask($this->staffA);
        $this->actingAs($this->hodA)->post(route('transport.trips.approve', $trip))->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('transport.trips.allocate', $trip), ['fleet_vehicle_id' => $car->id, 'driver_id' => $this->driver1->id])->assertSessionHasNoErrors();
        $this->travelTo('2026-12-09 09:00');
        $this->actingAs($this->officer)->post(route('transport.trips.complete', $trip), ['odometer_out' => 10000, 'odometer_in' => 10250, 'returned_at' => '2026-12-08 17:00'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('transport.fuel.store'), ['fleet_vehicle_id' => $car->id, 'filled_on' => '2026-12-09', 'litres' => 30, 'amount' => 37500])->assertSessionHasNoErrors();
        $this->ask($this->staffA2, ['departs_at' => '2026-12-10 08:00', 'returns_at' => '2026-12-10 12:00']);

        foreach (['fleet', 'trips', 'fuel', 'maintenance', 'costs'] as $r) {
            $this->actingAs($this->auditor)->get(route('transport.reports', ['report' => $r]))->assertOk();
        }
        $this->actingAs($this->auditor)->get(route('transport.reports', ['report' => 'trips']))->assertSee('Directorate A')->assertSee('250');
        $this->actingAs($this->auditor)->get(route('transport.reports', ['report' => 'costs']))->assertSee('KTS 101 AA')->assertSee('150.00'); // ₦37,500 over 250 km
        $this->actingAs($this->auditor)->get(route('transport.reports', ['report' => 'fleet', 'export' => 'csv']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        // Heads see their own trips report only; staff none
        $this->actingAs($this->dirA)->get(route('transport.reports'))->assertOk()->assertSee('Requests by department');
        $this->actingAs($this->dirA)->get(route('transport.reports', ['report' => 'fuel']))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('transport.reports'))->assertForbidden();

        $this->actingAs($this->officer)->get(route('dashboard'))->assertOk()->assertSee('Papers to renew')->assertSee('Vehicle requests');
        $this->actingAs($this->dirA)->get(route('dashboard'))->assertOk()->assertSee('Vehicle requests to approve');
        $this->actingAs($this->staffA)->get(route('transport.trips.index'))->assertOk()->assertSee($trip->number);

        // Reminders: the transport unit (papers, service, a licence), Driver Two's own licence; approver after a working day
        $this->travelTo('2026-12-14 09:00'); // the Monday after: Driver Two's licence expired, insurance 7 days away
        $this->artisan('transport:reminders')->assertSuccessful();
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'KTS 101 AA insurance') && str_contains($n->detail, 'Service due'));
        Notification::assertSentTo($this->driver2, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'your driving licence'));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'waiting for your approval'));
    }
}
