<?php

namespace App\Services\Transport;

use App\Enums\FleetStatus;
use App\Enums\MaintenanceKind;
use App\Models\FleetFuel;
use App\Models\FleetJob;
use App\Models\FleetVehicle;
use App\Models\TripRequest;
use App\Models\User;
use App\Support\ReferenceNumber;
use App\Support\TransportAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Running the fleet: fuel bought for each vehicle (litres, amount, odometer, station, receipt)
 * and maintenance jobs (KTIRS/AGSD/JOB/…). A job that takes the vehicle off the road puts it in
 * the workshop until the last such job is closed; closing a service sets the next one.
 */
class WorkshopService
{
    public function recordFuel(array $data, User $by): FleetFuel
    {
        $this->mustBeOfficer($by);
        $vehicle = FleetVehicle::findOrFail($data['fleet_vehicle_id']);
        if ($vehicle->status === FleetStatus::Disposed) {
            throw ValidationException::withMessages(['fleet_vehicle_id' => 'This vehicle has been disposed of.']);
        }
        $date = CarbonImmutable::parse($data['filled_on']);
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['filled_on' => 'The date cannot be in the future.']);
        }
        $km = isset($data['odometer']) && $data['odometer'] !== '' ? (int) $data['odometer'] : null;
        if ($km !== null) {
            $last = FleetFuel::where('fleet_vehicle_id', $vehicle->id)->whereNotNull('odometer')->where('filled_on', '<=', $date->toDateString())
                ->orderByDesc('filled_on')->orderByDesc('id')->value('odometer');
            if ($last !== null && $km < $last) {
                throw ValidationException::withMessages(['odometer' => 'Lower than at the last fill ('.number_format($last).' km).']);
            }
        }
        if (($data['trip_request_id'] ?? null) && ! TripRequest::whereKey($data['trip_request_id'])->where('fleet_vehicle_id', $vehicle->id)->exists()) {
            throw ValidationException::withMessages(['trip_request_id' => 'That trip was not made in this vehicle.']);
        }

        $fill = DB::transaction(function () use ($data, $vehicle, $date, $km, $by) {
            $fill = FleetFuel::create([
                'fleet_vehicle_id' => $vehicle->id, 'filled_on' => $date, 'litres' => $data['litres'], 'amount' => $data['amount'], 'odometer' => $km,
                'station' => $data['station'] ?? null, 'receipt_no' => $data['receipt_no'] ?? null, 'driver_id' => $data['driver_id'] ?? null,
                'trip_request_id' => $data['trip_request_id'] ?? null, 'notes' => $data['notes'] ?? null, 'recorded_by' => $by->id,
            ]);
            if ($km !== null && $km > $vehicle->odometer) {
                $vehicle->forceFill(['odometer' => $km])->save();
            }

            return $fill;
        });
        activity('transport')->causedBy($by)->performedOn($vehicle)->event('fuel')
            ->log($vehicle->plate_number.': '.rtrim(rtrim(number_format((float) $fill->litres, 2), '0'), '.').' litres, ₦'.number_format((float) $fill->amount, 2));

        return $fill;
    }

    /** A manager removes a fuel entry made in error. */
    public function deleteFuel(FleetFuel $fill, string $reason, User $by): void
    {
        if (! TransportAccess::isManager($by)) {
            throw new AuthorizationException('Only a transport manager deletes a fuel entry.');
        }
        activity('transport')->causedBy($by)->performedOn($fill->vehicle)->event('fuel_deleted')
            ->withProperties($fill->only(['filled_on', 'litres', 'amount', 'odometer', 'receipt_no']))->log('Deleted a fuel entry for '.$fill->vehicle->plate_number.': '.$reason);
        $fill->delete();
    }

    public function openJob(array $data, User $by): FleetJob
    {
        $this->mustBeOfficer($by);
        $vehicle = FleetVehicle::findOrFail($data['fleet_vehicle_id']);
        if ($vehicle->status === FleetStatus::Disposed) {
            throw ValidationException::withMessages(['fleet_vehicle_id' => 'This vehicle has been disposed of.']);
        }
        $date = CarbonImmutable::parse($data['opened_on']);
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['opened_on' => 'The date cannot be in the future.']);
        }
        $offRoad = ! empty($data['off_road']);

        $job = DB::transaction(function () use ($data, $vehicle, $date, $offRoad, $by) {
            $job = FleetJob::create([
                'number' => ReferenceNumber::transport('JOB'), 'fleet_vehicle_id' => $vehicle->id, 'kind' => MaintenanceKind::from($data['kind']),
                'description' => $data['description'], 'workshop' => $data['workshop'] ?? null, 'opened_on' => $date,
                'odometer' => ($data['odometer'] ?? null) ?: null, 'off_road' => $offRoad, 'status' => 'open', 'recorded_by' => $by->id,
            ]);
            if ($offRoad && $vehicle->status === FleetStatus::Active) {
                $vehicle->forceFill(['status' => FleetStatus::UnderRepair])->save();
                $vehicle->events()->create(['action' => 'workshop', 'note' => $job->number.': '.$job->kind->label().($job->workshop ? ' at '.$job->workshop : ''), 'user_id' => $by->id]);
            }
            if ($job->odometer && $job->odometer > $vehicle->odometer) {
                $vehicle->forceFill(['odometer' => $job->odometer])->save();
            }

            return $job;
        });
        activity('transport')->causedBy($by)->performedOn($job)->event('job_opened')->log('Opened '.$job->number.' on '.$vehicle->plate_number.': '.$job->kind->label());

        return $job;
    }

    public function closeJob(FleetJob $job, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! $job->isOpen()) {
            throw ValidationException::withMessages(['closed_on' => 'This job is already closed.']);
        }
        $date = CarbonImmutable::parse($data['closed_on']);
        if ($date->isFuture() || $date->lt($job->opened_on)) {
            throw ValidationException::withMessages(['closed_on' => 'The date must be between the day it opened and today.']);
        }
        $vehicle = $job->vehicle;
        $km = ($data['odometer'] ?? null) ? (int) $data['odometer'] : $job->odometer;

        DB::transaction(function () use ($job, $data, $date, $km, $vehicle, $by) {
            $job->forceFill([
                'status' => 'done', 'closed_on' => $date, 'cost' => $data['cost'] ?? null, 'work_done' => $data['work_done'], 'payment_ref' => $data['payment_ref'] ?? null,
                'odometer' => $km, 'closed_by' => $by->id,
            ])->save();
            $updates = [];
            if ($km && $km > $vehicle->odometer) {
                $updates['odometer'] = $km;
            }
            if (($data['next_service_km'] ?? null) || ($data['next_service_on'] ?? null)) {
                $updates['next_service_km'] = ($data['next_service_km'] ?? null) ?: null;
                $updates['next_service_on'] = ($data['next_service_on'] ?? null) ?: null;
            }
            $stillIn = FleetJob::open()->where('fleet_vehicle_id', $vehicle->id)->where('off_road', true)->exists();
            if ($vehicle->status === FleetStatus::UnderRepair && ! $stillIn) {
                $updates['status'] = FleetStatus::Active;
                $vehicle->events()->create(['action' => 'repaired', 'note' => $job->number.' closed.', 'user_id' => $by->id]);
            }
            if ($updates) {
                $vehicle->forceFill($updates)->save();
            }
        });
        activity('transport')->causedBy($by)->performedOn($job)->event('job_closed')
            ->log('Closed '.$job->number.' on '.$vehicle->plate_number.($job->cost !== null ? ': ₦'.number_format((float) $job->cost, 2) : ''));
    }

    /**
     * Kilometres per litre from a vehicle's fills (in date order, with odometer readings): the
     * distance from the first reading to the last over the litres bought after the first.
     */
    public static function kmPerLitre(Collection $fills): ?float
    {
        $read = $fills->filter(fn ($f) => $f->odometer !== null)->sortBy(fn ($f) => [$f->filled_on->toDateString(), $f->id])->values();
        if ($read->count() < 2) {
            return null;
        }
        $km = $read->last()->odometer - $read->first()->odometer;
        $litres = $read->slice(1)->sum(fn ($f) => (float) $f->litres);

        return $litres > 0 && $km > 0 ? round($km / $litres, 1) : null;
    }

    private function mustBeOfficer(User $by): void
    {
        if (! TransportAccess::isOfficer($by)) {
            throw new AuthorizationException('Only transport officers keep fuel and maintenance records.');
        }
    }
}
