<?php

namespace App\Services\Transport;

use App\Enums\FleetDisposal;
use App\Enums\FleetKind;
use App\Enums\FleetStatus;
use App\Enums\FuelType;
use App\Enums\TripStatus;
use App\Models\Department;
use App\Models\FleetDriver;
use App\Models\FleetJob;
use App\Models\FleetVehicle;
use App\Models\TripRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ReferenceNumber;
use App\Support\TransportAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The fleet register and the drivers. Transport officers register vehicles (numbered
 * KTIRS/AGSD/FLT/…), attach them to a department or an officer with a regular driver, record
 * renewed papers, ground a vehicle that is unsafe and put it back on the road. Managers register
 * drivers and dispose of vehicles. Every step is kept in the vehicle's history.
 */
class FleetService
{
    public const DETAILS = ['kind', 'make', 'model', 'year', 'colour', 'chassis_number', 'engine_number', 'fuel_type', 'seats', 'acquired_on', 'cost', 'notes'];

    public function register(array $data, User $by): FleetVehicle
    {
        $this->mustBeOfficer($by);
        $plate = $this->plate($data['plate_number']);
        if (FleetVehicle::where('plate_number', $plate)->exists()) {
            throw ValidationException::withMessages(['plate_number' => 'A vehicle with this plate number is already in the fleet.']);
        }
        $fleetNo = isset($data['fleet_no']) && trim((string) $data['fleet_no']) !== '' ? mb_strtoupper(trim($data['fleet_no'])) : null;
        if ($fleetNo && FleetVehicle::where('fleet_no', $fleetNo)->exists()) {
            throw ValidationException::withMessages(['fleet_no' => 'Another vehicle already carries this fleet number.']);
        }

        $vehicle = DB::transaction(function () use ($data, $by, $plate, $fleetNo) {
            $vehicle = FleetVehicle::create(collect($data)->only(self::DETAILS)->all() + [
                'fleet_no' => $fleetNo ?? ReferenceNumber::transport('FLT'), 'plate_number' => $plate, 'status' => FleetStatus::Active,
                'odometer' => (int) ($data['odometer'] ?? 0), 'insurance_expires_on' => $data['insurance_expires_on'] ?? null,
                'licence_expires_on' => $data['licence_expires_on'] ?? null, 'roadworthiness_expires_on' => $data['roadworthiness_expires_on'] ?? null,
                'next_service_km' => $data['next_service_km'] ?? null, 'next_service_on' => $data['next_service_on'] ?? null, 'created_by' => $by->id,
            ]);
            $vehicle->kind = FleetKind::from($data['kind']);
            $vehicle->fuel_type = FuelType::from($data['fuel_type'] ?? 'petrol');
            $vehicle->save();
            $this->log($vehicle, 'registered', $by, number_format($vehicle->odometer).' km on the odometer.');

            return $vehicle;
        });
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_registered')->log('Registered '.$vehicle->label());

        if (array_filter([$data['directorate_id'] ?? null, $data['department_id'] ?? null, $data['assigned_user_id'] ?? null, $data['driver_id'] ?? null])) {
            $this->attach($vehicle, $data, 'On registration.', $by);
        }

        return $vehicle->fresh();
    }

    /** The details of the vehicle (not its papers, attachment or odometer, which have their own steps). */
    public function update(FleetVehicle $vehicle, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $plate = $this->plate($data['plate_number'] ?? $vehicle->plate_number);
        if ($plate !== $vehicle->plate_number && FleetVehicle::where('plate_number', $plate)->exists()) {
            throw ValidationException::withMessages(['plate_number' => 'A vehicle with this plate number is already in the fleet.']);
        }
        $vehicle->fill(collect($data)->only(self::DETAILS)->all() + ['plate_number' => $plate]);
        $changed = array_keys($vehicle->getDirty());
        $vehicle->save();
        if ($changed) {
            $this->log($vehicle, 'updated', $by, 'Changed: '.implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), $changed)).'.');
            activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_updated')->withProperties(['fields' => $changed])->log('Updated '.$vehicle->plate_number);
        }
    }

    /** Attach to a department or unit (or the pool), an officer, and a regular driver. */
    public function attach(FleetVehicle $vehicle, array $data, ?string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustNotBeDisposed($vehicle, 'directorate_id');
        $dir = ($data['directorate_id'] ?? null) ? (int) $data['directorate_id'] : null;
        $unit = null;
        if ($data['department_id'] ?? null) {
            $u = Department::findOrFail($data['department_id']);
            [$dir, $unit] = [$u->directorate_id, $u->id];
        }
        $officer = ($data['assigned_user_id'] ?? null) ? User::active()->find($data['assigned_user_id']) : null;
        if (($data['assigned_user_id'] ?? null) && ! $officer) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Choose an active member of staff.']);
        }
        if ($officer && ! $dir) {
            [$dir, $unit] = [$officer->directorate_id, $officer->department_id];
        }
        $driverId = ($data['driver_id'] ?? null) ? (int) $data['driver_id'] : null;
        if ($driverId && ! FleetDriver::where('user_id', $driverId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['driver_id' => 'Choose a registered driver.']);
        }
        $vehicle->forceFill(['directorate_id' => $dir, 'department_id' => $unit, 'assigned_user_id' => $officer?->id, 'driver_id' => $driverId])->save();
        $vehicle->load('department', 'directorate', 'officer', 'driver');
        $where = $vehicle->attachedTo().($officer ? ', official vehicle of '.$officer->name : '').($vehicle->driver ? '; driver '.$vehicle->driver->name : '; no regular driver');
        $this->log($vehicle, 'attached', $by, $where.($note ? '. '.$note : '.'));
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_attached')->log($vehicle->plate_number.' attached: '.$where);
        foreach ([$officer, $vehicle->driver] as $person) {
            if ($person && ! $person->is($by)) {
                $person->notify(new OfficeNotice('Vehicle '.$vehicle->plate_number.' is now in your care', $where.'.', 'transport.trips.index', [], 'Transport'));
            }
        }
    }

    /** New expiry date for a paper (insurance, vehicle licence, roadworthiness). */
    public function renewPapers(FleetVehicle $vehicle, string $paper, string $until, ?string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustNotBeDisposed($vehicle, 'paper');
        $label = FleetVehicle::PAPERS[$paper] ?? throw ValidationException::withMessages(['paper' => 'Choose a paper.']);
        $date = CarbonImmutable::parse($until);
        if ($date->lte(today())) {
            throw ValidationException::withMessages(['expires_on' => 'The new expiry date must be in the future.']);
        }
        $old = $vehicle->{$paper};
        $vehicle->forceFill([$paper => $date])->save();
        $this->log($vehicle, 'papers', $by, $label.' to '.$date->format('j M Y').($old ? ' (was '.$old->format('j M Y').')' : '').($note ? '. '.$note : '.'));
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_papers')->log($vehicle->plate_number.': '.$label.' renewed to '.$date->format('j M Y'));
    }

    /** Put right an odometer reading entered wrongly (or after a meter change). */
    public function correctOdometer(FleetVehicle $vehicle, int $km, string $reason, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustNotBeDisposed($vehicle, 'odometer');
        $old = $vehicle->odometer;
        $vehicle->forceFill(['odometer' => $km])->save();
        $this->log($vehicle, 'odometer', $by, number_format($old).' km to '.number_format($km).' km: '.$reason);
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_odometer')->log($vehicle->plate_number.' odometer corrected to '.$km.': '.$reason);
    }

    /** Off the road (unsafe, papers missing, awaiting a decision); allocated trips must be moved. */
    public function ground(FleetVehicle $vehicle, string $reason, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! in_array($vehicle->status, [FleetStatus::Active, FleetStatus::UnderRepair], true)) {
            throw ValidationException::withMessages(['note' => $vehicle->plate_number.' is '.mb_strtolower($vehicle->status->label()).'.']);
        }
        $vehicle->forceFill(['status' => FleetStatus::Grounded, 'grounded_reason' => $reason])->save();
        $this->log($vehicle, 'grounded', $by, $reason);
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_grounded')->log('Grounded '.$vehicle->plate_number.': '.$reason);
    }

    public function restore(FleetVehicle $vehicle, ?string $note, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($vehicle->status !== FleetStatus::Grounded) {
            throw ValidationException::withMessages(['note' => $vehicle->plate_number.' is not grounded.']);
        }
        $inWorkshop = FleetJob::open()->where('fleet_vehicle_id', $vehicle->id)->where('off_road', true)->exists();
        $vehicle->forceFill(['status' => $inWorkshop ? FleetStatus::UnderRepair : FleetStatus::Active, 'grounded_reason' => null])->save();
        $this->log($vehicle, 'restored', $by, $note);
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_restored')->log($vehicle->plate_number.' back on the road');
    }

    /** A manager takes it out of the fleet (it stays in the records as disposed). */
    public function dispose(FleetVehicle $vehicle, string $method, string $on, string $note, User $by): void
    {
        if (! TransportAccess::isManager($by)) {
            throw new AuthorizationException('Only a transport manager disposes of vehicles.');
        }
        if ($vehicle->status === FleetStatus::Disposed) {
            throw ValidationException::withMessages(['method' => 'It has already been disposed of.']);
        }
        if (TripRequest::where('fleet_vehicle_id', $vehicle->id)->where('status', TripStatus::Allocated->value)->exists()) {
            throw ValidationException::withMessages(['method' => 'It is allocated to a trip; close or move the trip first.']);
        }
        if (FleetJob::open()->where('fleet_vehicle_id', $vehicle->id)->exists()) {
            throw ValidationException::withMessages(['method' => 'It has an open workshop job; close it first.']);
        }
        $date = CarbonImmutable::parse($on);
        if ($date->isAfter(today())) {
            throw ValidationException::withMessages(['disposed_on' => 'The date cannot be in the future.']);
        }
        $how = FleetDisposal::from($method);
        $vehicle->forceFill([
            'status' => FleetStatus::Disposed, 'disposed_on' => $date, 'disposal_method' => $how, 'disposal_note' => $note, 'disposed_by' => $by->id,
            'assigned_user_id' => null, 'driver_id' => null,
        ])->save();
        $this->log($vehicle, 'disposed', $by, $how->label().': '.$note);
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('vehicle_disposed')->log('Disposed of '.$vehicle->label().' ('.$how->label().')');
    }

    public function addDriver(array $data, User $by): FleetDriver
    {
        $this->mustBeManager($by);
        $user = User::active()->find($data['user_id']) ?? throw ValidationException::withMessages(['user_id' => 'Choose an active member of staff.']);
        if (FleetDriver::where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['user_id' => $user->name.' is already on the drivers\' list.']);
        }
        $driver = FleetDriver::create([
            'user_id' => $user->id, 'licence_number' => mb_strtoupper(trim($data['licence_number'])), 'licence_class' => $data['licence_class'] ?? null,
            'licence_expires_on' => $data['licence_expires_on'], 'notes' => $data['notes'] ?? null, 'is_active' => true, 'created_by' => $by->id,
        ]);
        activity('transport')->causedBy($by)->performedOn($driver)->event('driver_added')->log('Added driver '.$user->name);

        return $driver;
    }

    public function updateDriver(FleetDriver $driver, array $data, User $by): void
    {
        $this->mustBeManager($by);
        $active = (bool) ($data['is_active'] ?? $driver->is_active);
        if (! $active && $driver->is_active && TripRequest::where('driver_id', $driver->user_id)->where('status', TripStatus::Allocated->value)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'This driver has trips allocated; give them to another driver first.']);
        }
        $driver->fill([
            'licence_number' => mb_strtoupper(trim($data['licence_number'])), 'licence_class' => $data['licence_class'] ?? null,
            'licence_expires_on' => $data['licence_expires_on'], 'notes' => $data['notes'] ?? null, 'is_active' => $active,
        ]);
        $changed = array_keys($driver->getDirty());
        $driver->save();
        if (! $active) {
            FleetVehicle::where('driver_id', $driver->user_id)->update(['driver_id' => null]);
        }
        if ($changed) {
            activity('transport')->causedBy($by)->performedOn($driver)->event('driver_updated')->withProperties(['fields' => $changed])->log('Updated driver '.$driver->user->name);
        }
    }

    private function plate(string $plate): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim($plate)));
    }

    private function log(FleetVehicle $vehicle, string $action, User $by, ?string $note = null): void
    {
        $vehicle->events()->create(['action' => $action, 'note' => $note, 'user_id' => $by->id]);
    }

    private function mustNotBeDisposed(FleetVehicle $vehicle, string $field): void
    {
        if ($vehicle->status === FleetStatus::Disposed) {
            throw ValidationException::withMessages([$field => 'This vehicle has been disposed of.']);
        }
    }

    private function mustBeOfficer(User $by): void
    {
        if (! TransportAccess::isOfficer($by)) {
            throw new AuthorizationException('Only transport officers keep the fleet register.');
        }
    }

    private function mustBeManager(User $by): void
    {
        if (! TransportAccess::isManager($by)) {
            throw new AuthorizationException('Only a transport manager keeps the drivers\' list.');
        }
    }
}
