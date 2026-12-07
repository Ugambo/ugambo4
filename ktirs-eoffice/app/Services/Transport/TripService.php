<?php

namespace App\Services\Transport;

use App\Enums\FleetStatus;
use App\Enums\TripStatus;
use App\Models\FleetDriver;
use App\Models\FleetVehicle;
use App\Models\TripRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ExpiryState;
use App\Support\ReferenceNumber;
use App\Support\TransportAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Vehicle requests. Any member of staff asks for a vehicle (a transport officer may log one for a
 * caller); the head of their unit or department approves (Directors and above need no approval); a
 * transport officer allocates a vehicle and a driver, checking that neither is already out at that
 * time and that the vehicle's papers and the driver's licence are valid; when the vehicle is back
 * the officer or the driver closes the trip with the odometer readings.
 */
class TripService
{
    public function request(array $data, User $by): TripRequest
    {
        $requester = $by;
        if (($data['requester_id'] ?? null) && (int) $data['requester_id'] !== $by->id) {
            if (! TransportAccess::isOfficer($by)) {
                throw new AuthorizationException('Only transport officers ask for a vehicle on someone else\'s behalf.');
            }
            $requester = User::active()->find($data['requester_id']) ?? throw ValidationException::withMessages(['requester_id' => 'Choose an active member of staff.']);
        }
        $from = CarbonImmutable::parse($data['departs_at']);
        $to = CarbonImmutable::parse($data['returns_at']);
        if ($from->lt(now()->subHour())) {
            throw ValidationException::withMessages(['departs_at' => 'The trip cannot start in the past.']);
        }
        if ($to->lte($from)) {
            throw ValidationException::withMessages(['returns_at' => 'The return must be after the departure.']);
        }
        if ($from->diffInDays($to) > 30) {
            throw ValidationException::withMessages(['returns_at' => 'A trip cannot be longer than 30 days.']);
        }
        $approver = TransportAccess::approverFor($requester);

        $trip = TripRequest::create([
            'number' => ReferenceNumber::transport('TRP'), 'requester_id' => $requester->id, 'directorate_id' => $requester->directorate_id,
            'department_id' => $requester->department_id, 'purpose' => $data['purpose'], 'destination' => $data['destination'],
            'departs_at' => $from, 'returns_at' => $to, 'passengers' => (int) ($data['passengers'] ?? 1), 'passenger_names' => $data['passenger_names'] ?? null,
            'status' => $approver ? TripStatus::PendingApproval : TripStatus::Approved, 'approver_id' => $approver?->id,
            'decided_at' => $approver ? null : now(), 'decision_note' => $approver ? null : 'No approval needed.', 'created_by' => $by->id,
        ]);
        activity('transport')->causedBy($by)->performedOn($trip)->event('trip_requested')
            ->log('Asked for a vehicle '.$trip->number.($requester->is($by) ? '' : ' for '.$requester->name).': '.$trip->destination);

        if ($approver) {
            $approver->notify($this->notice($trip, 'Vehicle request to approve: '.$requester->name, $trip->destination.', '.$trip->period().'. '.$trip->purpose));
        } else {
            $this->tellTeam($trip, $by, 'Vehicle needed: '.$trip->destination, $requester->name.', '.$trip->unitName().'. '.$trip->period().'.');
        }

        return $trip;
    }

    public function approve(TripRequest $trip, ?string $note, User $by): void
    {
        if (! TransportAccess::canApprove($by, $trip)) {
            throw new AuthorizationException('You do not approve this request.');
        }
        $trip->forceFill(['status' => TripStatus::Approved, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        activity('transport')->causedBy($by)->performedOn($trip)->event('trip_approved')->log('Approved '.$trip->number);
        $trip->requester->notify($this->notice($trip, 'Vehicle request approved: '.$trip->number, 'The transport unit will allocate a vehicle and driver.'.($note ? ' '.$note : '')));
        $this->tellTeam($trip, $by, 'Vehicle needed: '.$trip->destination, $trip->requester->name.', '.$trip->unitName().'. '.$trip->period().'. Approved by '.$by->name.'.');
    }

    public function reject(TripRequest $trip, string $reason, User $by): void
    {
        if (! TransportAccess::canApprove($by, $trip)) {
            throw new AuthorizationException('You do not approve this request.');
        }
        $trip->forceFill(['status' => TripStatus::Rejected, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $reason])->save();
        activity('transport')->causedBy($by)->performedOn($trip)->event('trip_rejected')->log('Did not approve '.$trip->number.': '.$reason);
        $trip->requester->notify($this->notice($trip, 'Vehicle request not approved: '.$trip->number, $by->name.': '.$reason));
    }

    /**
     * Give an approved request a vehicle and a driver, or change them before it leaves.
     *
     * @return string[] warnings (the vehicle papers that expire during the trip, a full vehicle)
     */
    public function allocate(TripRequest $trip, FleetVehicle $vehicle, User $driver, ?string $note, User $by): array
    {
        if (! TransportAccess::isOfficer($by)) {
            throw new AuthorizationException('Only transport officers allocate vehicles.');
        }
        if (! in_array($trip->status, [TripStatus::Approved, TripStatus::Allocated], true)) {
            throw ValidationException::withMessages(['fleet_vehicle_id' => 'Only an approved request is given a vehicle.']);
        }
        if ($vehicle->status !== FleetStatus::Active) {
            throw ValidationException::withMessages(['fleet_vehicle_id' => $vehicle->plate_number.' is '.mb_strtolower($vehicle->status->label()).'.']);
        }
        if ($expired = $vehicle->expiredPapers()) {
            throw ValidationException::withMessages(['fleet_vehicle_id' => $vehicle->plate_number.' cannot go out: '.implode(', ', $expired).' expired.']);
        }
        $licence = FleetDriver::where('user_id', $driver->id)->where('is_active', true)->first();
        if (! $licence || ! $driver->is_active) {
            throw ValidationException::withMessages(['driver_id' => 'Choose a registered driver.']);
        }
        if (ExpiryState::of($licence->licence_expires_on) === 'expired') {
            throw ValidationException::withMessages(['driver_id' => $driver->name.'\'s driving licence has expired.']);
        }
        $clash = TripRequest::overlapping($trip->departs_at, $trip->returns_at)->whereKeyNot($trip->id)
            ->where(fn ($q) => $q->where('fleet_vehicle_id', $vehicle->id)->orWhere('driver_id', $driver->id))->first();
        if ($clash) {
            $field = $clash->fleet_vehicle_id === $vehicle->id ? 'fleet_vehicle_id' : 'driver_id';
            $what = $field === 'fleet_vehicle_id' ? $vehicle->plate_number : $driver->name;
            throw ValidationException::withMessages([$field => $what.' is already on '.$clash->number.' ('.$clash->destination.', '.$clash->period().').']);
        }

        $warnings = [];
        foreach (FleetVehicle::PAPERS as $col => $label) {
            if ($vehicle->{$col} && $vehicle->{$col}->lt($trip->returns_at->copy()->startOfDay())) {
                $warnings[] = $label.' expires during the trip ('.$vehicle->{$col}->format('j M Y').').';
            }
        }
        if ($licence->licence_expires_on->lt($trip->returns_at->copy()->startOfDay())) {
            $warnings[] = 'The driver\'s licence expires during the trip.';
        }
        if ($vehicle->seats && $trip->passengers + 1 > $vehicle->seats) {
            $warnings[] = $vehicle->plate_number.' seats '.$vehicle->seats.' with the driver; '.$trip->passengers.' passenger(s) asked.';
        }

        $previous = $trip->status === TripStatus::Allocated ? [$trip->fleet_vehicle_id, $trip->driver_id] : null;
        $trip->forceFill([
            'status' => TripStatus::Allocated, 'fleet_vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'allocated_by' => $by->id, 'allocated_at' => now(),
            'allocation_note' => $note,
        ])->save();
        activity('transport')->causedBy($by)->performedOn($trip)->event('trip_allocated')
            ->log(($previous ? 'Changed ' : 'Allocated ').$trip->number.': '.$vehicle->plate_number.', driver '.$driver->name);

        $detail = $vehicle->label().', driver '.$driver->name.($driver->phone ? ' ('.$driver->phone.')' : '').'. '.$trip->period().'.';
        if (! $trip->requester->is($by)) {
            $trip->requester->notify($this->notice($trip, 'Vehicle allocated for '.$trip->destination, $detail));
        }
        if (! $driver->is($by) && (! $previous || $previous[1] !== $driver->id || $previous[0] !== $vehicle->id)) {
            $driver->notify($this->notice($trip, 'Trip for you: '.$trip->destination, $vehicle->label().'. '.$trip->requester->name.', '.$trip->period().'.'));
        }
        if ($previous && $previous[1] !== $driver->id && ($old = User::find($previous[1])) && ! $old->is($by)) {
            $old->notify($this->notice($trip, 'Trip taken off you: '.$trip->number, 'Another driver will take it.'));
        }

        return $warnings;
    }

    /** The vehicle is back: the officer or the driver records the odometer readings. */
    public function complete(TripRequest $trip, array $data, User $by): void
    {
        if (! TransportAccess::isOfficer($by) && $trip->driver_id !== $by->id) {
            throw new AuthorizationException('The transport unit or the driver closes a trip.');
        }
        if ($trip->status !== TripStatus::Allocated) {
            throw ValidationException::withMessages(['odometer_in' => 'Only an allocated trip is closed.']);
        }
        $out = (int) $data['odometer_out'];
        $in = (int) $data['odometer_in'];
        if ($in < $out) {
            throw ValidationException::withMessages(['odometer_in' => 'The reading on return cannot be lower than at departure.']);
        }
        if ($in - $out > 5000) {
            throw ValidationException::withMessages(['odometer_in' => 'That is more than 5,000 km for one trip; check the readings.']);
        }
        $back = CarbonImmutable::parse($data['returned_at']);
        if ($back->isFuture()) {
            throw ValidationException::withMessages(['returned_at' => 'The return cannot be in the future.']);
        }
        if ($back->lt($trip->departs_at)) {
            throw ValidationException::withMessages(['returned_at' => 'The return cannot be before the departure.']);
        }

        DB::transaction(function () use ($trip, $out, $in, $back, $data, $by) {
            $trip->forceFill([
                'status' => TripStatus::Completed, 'odometer_out' => $out, 'odometer_in' => $in, 'returned_at' => $back,
                'completion_note' => $data['note'] ?? null, 'completed_by' => $by->id,
            ])->save();
            $vehicle = $trip->vehicle;
            if ($vehicle && $in > $vehicle->odometer) {
                $vehicle->forceFill(['odometer' => $in])->save();
            }
        });
        activity('transport')->causedBy($by)->performedOn($trip)->event('trip_completed')->log('Closed '.$trip->number.': '.number_format($in - $out).' km');
    }

    /** The requester withdraws it, or the transport unit cancels it (with a reason). */
    public function cancel(TripRequest $trip, string $reason, User $by): void
    {
        $officer = TransportAccess::isOfficer($by);
        if (! $officer && $trip->requester_id !== $by->id && $trip->created_by !== $by->id) {
            throw new AuthorizationException('The person who asked, or the transport unit, cancels a request.');
        }
        if (! $trip->status->isOpen()) {
            throw ValidationException::withMessages(['reason' => 'This request is '.mb_strtolower($trip->status->label()).'.']);
        }
        $was = $trip->status;
        $trip->forceFill(['status' => TripStatus::Cancelled, 'cancel_reason' => $reason, 'cancelled_by' => $by->id])->save();
        activity('transport')->causedBy($by)->performedOn($trip)->event('trip_cancelled')->log('Cancelled '.$trip->number.': '.$reason);

        $tell = collect();
        if (! $trip->requester->is($by)) {
            $tell->push($trip->requester);
        }
        if ($was === TripStatus::Allocated && $trip->driver) {
            $tell->push($trip->driver);
        }
        if ($was === TripStatus::PendingApproval && $trip->approver) {
            $tell->push($trip->approver);
        }
        Notification::send($tell->reject(fn ($u) => $u->is($by))->unique('id'), $this->notice($trip, 'Vehicle request cancelled: '.$trip->number, $trip->destination.', '.$trip->period().'. '.$reason));
    }

    private function tellTeam(TripRequest $trip, User $by, string $headline, string $detail): void
    {
        $team = TransportAccess::team()->reject(fn ($u) => $u->is($by));
        if ($team->isNotEmpty()) {
            Notification::send($team, $this->notice($trip, $headline, $detail));
        }
    }

    private function notice(TripRequest $trip, string $headline, string $detail): OfficeNotice
    {
        return new OfficeNotice($headline, $detail, 'transport.trips.show', [$trip->id], 'Transport');
    }
}
