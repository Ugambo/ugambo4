<?php

namespace App\Services\RoadTax;

use App\Enums\OffenceStatus;
use App\Enums\PlateStatus;
use App\Enums\RoadPaperKind;
use App\Enums\VehicleStatus;
use App\Enums\VehicleType;
use App\Models\OffenceTicket;
use App\Models\Plate;
use App\Models\RoadFee;
use App\Models\RoadListItem;
use App\Models\RoadPaper;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ReferenceNumber;
use App\Support\RoadTaxAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The vehicle register, the papers issued (with their fees) and road offences.
 * Fees are paid into the bank or through the licensing platform; the receipt
 * reference is recorded here. Every step is logged ("road_taxes").
 */
class RoadTaxService
{
    /**
     * A new registration: the vehicle goes on the register with a plate from the office's stock
     * (or a plate number issued elsewhere), the registration fee is recorded and, if asked, its
     * first vehicle licence too.
     */
    public function registerVehicle(array $data, User $by): Vehicle
    {
        $office = (int) $data['revenue_centre_id'];
        $this->mustWorkAt($by, $office);
        $on = $this->date($data['registered_on'] ?? null, 'registered_on');

        return DB::transaction(function () use ($data, $by, $office, $on) {
            $plate = null;
            if (! empty($data['plate_id'])) {
                $plate = Plate::lockForUpdate()->find($data['plate_id']);
                $atOffice = $plate && ($plate->revenue_centre_id === $office || ($plate->revenue_centre_id === null && RoadTaxAccess::isManager($by)));
                if (! $plate || $plate->status !== PlateStatus::InStock || ! $atOffice) {
                    throw ValidationException::withMessages(['plate_id' => 'That plate is not in this office\'s stock.']);
                }
                $data['plate_number'] = $plate->number;
            }
            $number = self::formatPlate((string) ($data['plate_number'] ?? ''));
            if ($number === '') {
                throw ValidationException::withMessages(['plate_number' => 'Choose a plate from stock or enter the plate number.']);
            }
            $this->plateFree($number);

            $vehicle = $this->newVehicle($data + ['plate_number' => $number, 'registered_on' => $on], $by);
            if ($plate) {
                $plate->forceFill(['status' => PlateStatus::Issued, 'vehicle_id' => $vehicle->id, 'issued_on' => $on])->save();
            }
            $this->makePaper($vehicle, RoadPaperKind::Registration, [
                'issued_on' => $on, 'amount' => $data['amount'] ?? null, 'receipt_reference' => $data['receipt_reference'] ?? null,
                'revenue_centre_id' => $office, 'road_agent_id' => $data['road_agent_id'] ?? null, 'number' => $data['number'] ?? null,
                'meta' => ['plate' => $number],
            ], $by);
            if (! empty($data['with_licence'])) {
                $this->makePaper($vehicle, RoadPaperKind::VehicleLicence, [
                    'issued_on' => $on, 'amount' => $data['licence_amount'] ?? null, 'amount_field' => 'licence_amount', 'receipt_reference' => $data['receipt_reference'] ?? null,
                    'revenue_centre_id' => $office, 'road_agent_id' => $data['road_agent_id'] ?? null,
                ], $by);
            }
            $this->log($by, $vehicle, 'vehicle_registered', 'Registered '.$number.' ('.$vehicle->owner_name.')');

            return $vehicle;
        });
    }

    /** A vehicle registered before (or on the platform) added to the register without a fee. */
    public function addExistingVehicle(array $data, User $by): Vehicle
    {
        $this->mustWorkAt($by, (int) $data['revenue_centre_id']);
        $number = self::formatPlate((string) ($data['plate_number'] ?? ''));
        $this->plateFree($number);
        if (! empty($data['registered_on'])) {
            $this->date($data['registered_on'], 'registered_on');
        }
        $vehicle = $this->newVehicle(['plate_number' => $number] + $data, $by);
        $this->log($by, $vehicle, 'vehicle_added', 'Added '.$number.' to the register (registered before)');

        return $vehicle;
    }

    public function updateVehicle(Vehicle $vehicle, array $data, User $by): void
    {
        $this->mustWorkAt($by, $vehicle->revenue_centre_id);
        $vehicle->fill(collect($data)->only(['vehicle_type', 'make', 'model', 'colour', 'year', 'chassis_number', 'engine_number', 'owner_phone', 'owner_address', 'owner_tin', 'note'])->all())->save();
        $this->log($by, $vehicle, 'vehicle_updated', 'Updated the details of '.$vehicle->plate_number);
    }

    public function setStatus(Vehicle $vehicle, VehicleStatus $status, string $note, User $by): void
    {
        $this->mustWorkAt($by, $vehicle->revenue_centre_id);
        $vehicle->forceFill(['status' => $status, 'note' => trim(($vehicle->note ? $vehicle->note."\n" : '').today()->format('j M Y').': '.$status->label().'. '.$note)])->save();
        $this->log($by, $vehicle, 'vehicle_status', $vehicle->plate_number.': '.$status->label(), ['note' => $note]);
    }

    /** A paper for a vehicle on the register (renewal, permit, change of ownership…) or for a person (driver's licence, learner's permit). */
    public function issuePaper(?Vehicle $vehicle, RoadListItem|RoadPaperKind|string $kind, array $data, User $by): RoadPaper
    {
        $kind = RoadListItem::paper($kind);
        $office = (int) $data['revenue_centre_id'];
        $this->mustWorkAt($by, $office);
        if ($kind->is(RoadPaperKind::Registration)) {
            throw ValidationException::withMessages(['kind' => 'A registration is recorded when the vehicle is registered.']);
        }
        if ($kind->forPerson() ? $vehicle !== null : $vehicle === null) {
            throw ValidationException::withMessages(['kind' => $kind->forPerson() ? 'This is issued to a person, not a vehicle.' : 'Choose the vehicle.']);
        }
        if ($vehicle && $vehicle->status !== VehicleStatus::Active) {
            throw ValidationException::withMessages(['kind' => 'The vehicle is '.mb_strtolower($vehicle->status->label()).'.']);
        }
        $data['issued_on'] = $this->date($data['issued_on'] ?? null, 'issued_on');

        return DB::transaction(function () use ($vehicle, $kind, $data, $by) {
            if ($kind->is(RoadPaperKind::ChangeOfOwnership)) {
                if (blank($data['new_owner_name'] ?? null)) {
                    throw ValidationException::withMessages(['new_owner_name' => 'Enter the new owner.']);
                }
                $data['meta'] = ['previous_owner' => ['name' => $vehicle->owner_name, 'phone' => $vehicle->owner_phone, 'address' => $vehicle->owner_address]];
                $vehicle->forceFill(['owner_name' => $data['new_owner_name'], 'owner_phone' => $data['new_owner_phone'] ?? null, 'owner_address' => $data['new_owner_address'] ?? null, 'owner_tin' => $data['new_owner_tin'] ?? null])->save();
            }
            $paper = $this->makePaper($vehicle, $kind, $data, $by);
            $this->log($by, $paper, 'paper_issued', $kind->label().' '.$paper->number.($vehicle ? ' for '.$vehicle->plate_number : ' to '.$paper->holder_name).' (₦'.number_format((float) $paper->amount, 2).')');

            return $paper;
        });
    }

    /**
     * A registration or change of ownership done on the licensing platform, recorded from its export with
     * its fee. A change of ownership brings the register's owner up to date; a registration marks the
     * plate issued if it is in the Service's stock.
     */
    public function recordImported(Vehicle $vehicle, RoadListItem|RoadPaperKind|string $kind, array $data, User $by): RoadPaper
    {
        $kind = RoadListItem::paper($kind);
        $this->mustWorkAt($by, (int) $data['revenue_centre_id']);
        $data['issued_on'] = $this->date($data['issued_on'] ?? null, 'issued_on');
        $data['meta'] = ['imported' => true];
        if ($kind->is(RoadPaperKind::ChangeOfOwnership) && filled($data['holder_name'] ?? null) && $vehicle->owner_name !== $data['holder_name']) {
            $data['meta']['previous_owner'] = ['name' => $vehicle->owner_name, 'phone' => $vehicle->owner_phone, 'address' => $vehicle->owner_address];
            $vehicle->forceFill(['owner_name' => $data['holder_name'], 'owner_phone' => $data['holder_phone'] ?? null, 'owner_address' => null, 'owner_tin' => null])->save();
        }
        if ($kind->is(RoadPaperKind::Registration)) {
            $data['meta']['plate'] = $vehicle->plate_number;
            Plate::where('number', $vehicle->plate_number)->where('status', PlateStatus::InStock->value)
                ->update(['status' => PlateStatus::Issued->value, 'vehicle_id' => $vehicle->id, 'issued_on' => $data['issued_on']->toDateString()]);
        }
        $paper = $this->makePaper($vehicle, $kind, $data, $by);
        $this->log($by, $paper, 'paper_imported', $kind->label().' '.$paper->number.' for '.$vehicle->plate_number.' (from the licensing platform)');

        return $paper;
    }

    /** A paper recorded in error is cancelled (never deleted): its fee leaves the collections. */
    public function cancelPaper(RoadPaper $paper, string $reason, User $by): void
    {
        $sameDayOfficer = RoadTaxAccess::canWorkAt($by, $paper->revenue_centre_id) && $paper->created_at->isToday();
        if (! RoadTaxAccess::isManager($by) && ! $sameDayOfficer) {
            throw new AuthorizationException('Only a road taxes manager cancels a paper after the day it was recorded.');
        }
        if ($paper->cancelled_at) {
            throw ValidationException::withMessages(['reason' => 'This paper is already cancelled.']);
        }
        $paper->forceFill(['cancelled_at' => now(), 'cancel_reason' => $reason, 'cancelled_by' => $by->id])->save();
        $this->log($by, $paper, 'paper_cancelled', 'Cancelled '.$paper->kind->label().' '.$paper->number, ['reason' => $reason]);
    }

    // ---- Offences -----------------------------------------------------------------------

    public function book(array $data, User $by): OffenceTicket
    {
        $office = (int) $data['revenue_centre_id'];
        $this->mustWorkAt($by, $office);
        $on = $this->date($data['offence_on'] ?? null, 'offence_on');
        $offence = RoadListItem::offence((string) $data['offence']);
        $plate = filled($data['plate_number'] ?? null) ? self::formatPlate($data['plate_number']) : null;
        $vehicle = $plate ? Vehicle::where('plate_number', $plate)->first() : null;
        $fine = filled($data['fine'] ?? null) ? round((float) $data['fine'], 2) : (float) (RoadFee::lookup($offence->feeItem(), $vehicle?->vehicle_type)?->amount ?? 0);
        if ($fine <= 0) {
            throw ValidationException::withMessages(['fine' => 'Enter the fine: there is none for this offence in the fee schedule.']);
        }
        $number = filled($data['number'] ?? null) ? trim($data['number']) : ReferenceNumber::offenceTicket();
        if (OffenceTicket::where('number', $number)->exists()) {
            throw ValidationException::withMessages(['number' => 'That ticket number is already recorded.']);
        }
        $ticket = new OffenceTicket([
            'number' => $number, 'offence_on' => $on, 'location' => $data['location'], 'revenue_centre_id' => $office, 'plate_number' => $plate,
            'vehicle_id' => $vehicle?->id, 'offender_name' => $data['offender_name'], 'offender_phone' => $data['offender_phone'] ?? null,
            'offence' => $offence, 'fine' => $fine, 'impounded' => (bool) ($data['impounded'] ?? false), 'note' => $data['note'] ?? null, 'officer_id' => $by->id,
        ]);
        $ticket->status = OffenceStatus::Unpaid;
        $ticket->save();
        $this->log($by, $ticket, 'offence_booked', 'Booked '.$number.': '.$offence->label().($plate ? ' ('.$plate.')' : ''));

        return $ticket;
    }

    public function payFine(OffenceTicket $ticket, array $data, User $by): void
    {
        $this->mustWorkAt($by, $ticket->revenue_centre_id);
        $this->mustBeUnpaid($ticket);
        $on = $this->date($data['paid_on'] ?? null, 'paid_on');
        if ($on->lt($ticket->offence_on)) {
            throw ValidationException::withMessages(['paid_on' => 'The fine cannot be paid before the offence.']);
        }
        $ticket->forceFill(['status' => OffenceStatus::Paid, 'paid_on' => $on, 'receipt_reference' => $data['receipt_reference'], 'resolved_by' => $by->id])->save();
        $this->log($by, $ticket, 'fine_paid', 'Fine on '.$ticket->number.' paid (₦'.number_format((float) $ticket->fine, 2).')');
    }

    /** Waived (a manager) or charged to court (a manager or a head over the office), with the reason. */
    public function resolveOffence(OffenceTicket $ticket, OffenceStatus $status, string $note, User $by): void
    {
        $allowed = $status === OffenceStatus::Waived ? RoadTaxAccess::isManager($by) : RoadTaxAccess::canExplain($by, $ticket->revenue_centre_id);
        if (! $allowed || ! in_array($status, [OffenceStatus::Waived, OffenceStatus::Court], true)) {
            throw new AuthorizationException($status === OffenceStatus::Waived ? 'Only a road taxes manager waives a fine.' : 'Not allowed.');
        }
        $this->mustBeUnpaid($ticket);
        $ticket->forceFill(['status' => $status, 'resolved_by' => $by->id, 'note' => trim(($ticket->note ? $ticket->note."\n" : '').today()->format('j M Y').': '.$status->label().'. '.$note)])->save();
        $this->log($by, $ticket, 'offence_'.$status->value, $ticket->number.': '.$status->label(), ['note' => $note]);
    }

    public function release(OffenceTicket $ticket, string $on, User $by): void
    {
        $this->mustWorkAt($by, $ticket->revenue_centre_id);
        if (! $ticket->isHeld()) {
            throw ValidationException::withMessages(['released_on' => 'The vehicle is not held.']);
        }
        if ($ticket->status === OffenceStatus::Unpaid) {
            throw ValidationException::withMessages(['released_on' => 'Record the fine paid (or waived) before releasing the vehicle.']);
        }
        $date = $this->date($on, 'released_on');
        $ticket->forceFill(['released_on' => $date])->save();
        $this->log($by, $ticket, 'vehicle_released', 'Released the vehicle held on '.$ticket->number);
    }

    // ---- Helpers ------------------------------------------------------------------------

    /** Upper case, single spaces: "ktn 123  aa" → "KTN 123 AA". */
    public static function formatPlate(string $plate): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', $plate)));
    }

    /** The fee and expiry for a paper, from the fee schedule. @return array{amount: ?float, expires_on: ?string} */
    public static function feeFor(RoadListItem|RoadPaperKind|string $kind, RoadListItem|VehicleType|string|null $type, CarbonImmutable $issued): array
    {
        $kind = RoadListItem::paper($kind);
        $fee = RoadFee::lookup($kind->value, $type);
        $months = $fee?->validity_months ?: ($kind->expires() ? 12 : null);

        return ['amount' => $fee ? (float) $fee->amount : null, 'expires_on' => $kind->expires() && $months ? $issued->addMonths($months)->subDay()->toDateString() : null];
    }

    private function newVehicle(array $data, User $by): Vehicle
    {
        if (filled($data['chassis_number'] ?? null) && Vehicle::where('chassis_number', $data['chassis_number'])->exists()) {
            throw ValidationException::withMessages(['chassis_number' => 'A vehicle with this chassis number is already on the register.']);
        }
        $vehicle = new Vehicle(collect($data)->only((new Vehicle)->getFillable())->all());
        $vehicle->status = VehicleStatus::Active;
        $vehicle->created_by = $by->id;
        $vehicle->save();

        return $vehicle;
    }

    private function makePaper(?Vehicle $vehicle, RoadListItem|RoadPaperKind $kind, array $data, User $by): RoadPaper
    {
        $kind = RoadListItem::paper($kind);
        $issued = CarbonImmutable::parse($data['issued_on']);
        $defaults = self::feeFor($kind, $vehicle?->vehicle_type, $issued);
        $amount = filled($data['amount'] ?? null) ? round((float) $data['amount'], 2) : $defaults['amount'];
        if ($amount === null) {
            throw ValidationException::withMessages([$data['amount_field'] ?? 'amount' => 'Enter the fee: there is none for '.mb_strtolower($kind->label()).' in the fee schedule.']);
        }
        $expires = $kind->expires() ? (filled($data['expires_on'] ?? null) ? CarbonImmutable::parse($data['expires_on'])->toDateString() : $defaults['expires_on']) : null;
        if ($expires && $expires <= $issued->toDateString()) {
            throw ValidationException::withMessages(['expires_on' => 'The expiry must be after the date of issue.']);
        }
        $number = filled($data['number'] ?? null) ? trim($data['number']) : ReferenceNumber::roadPaper($kind);
        if (RoadPaper::where('number', $number)->exists()) {
            throw ValidationException::withMessages(['number' => 'That paper number is already recorded.']);
        }

        return RoadPaper::create([
            'number' => $number, 'kind' => $kind, 'vehicle_id' => $vehicle?->id,
            'holder_name' => $vehicle ? $vehicle->owner_name : $data['holder_name'], 'holder_phone' => $vehicle ? $vehicle->owner_phone : ($data['holder_phone'] ?? null),
            'issued_on' => $issued, 'expires_on' => $expires, 'amount' => $amount, 'receipt_reference' => $data['receipt_reference'] ?? null,
            'revenue_centre_id' => $data['revenue_centre_id'], 'road_agent_id' => $data['road_agent_id'] ?? null, 'meta' => $data['meta'] ?? null,
            'note' => $data['note'] ?? null, 'source' => $data['source'] ?? 'manual', 'issued_by' => $by->id,
        ]);
    }

    private function plateFree(string $number): void
    {
        if ($number === '') {
            throw ValidationException::withMessages(['plate_number' => 'Enter the plate number.']);
        }
        if (Vehicle::where('plate_number', $number)->exists()) {
            throw ValidationException::withMessages(['plate_number' => $number.' is already on the register.']);
        }
    }

    private function mustWorkAt(User $by, ?int $office): void
    {
        if (! RoadTaxAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on road taxes at this office.');
        }
    }

    private function mustBeUnpaid(OffenceTicket $ticket): void
    {
        if ($ticket->status !== OffenceStatus::Unpaid) {
            throw ValidationException::withMessages(['status' => 'This ticket is already '.mb_strtolower($ticket->status->label()).'.']);
        }
    }

    private function date(?string $value, string $field): CarbonImmutable
    {
        $date = $value ? CarbonImmutable::parse($value)->startOfDay() : CarbonImmutable::today();
        if ($date->isAfter(today())) {
            throw ValidationException::withMessages([$field => 'The date cannot be in the future.']);
        }

        return $date;
    }

    private function log(User $by, $subject, string $event, string $text, array $props = []): void
    {
        activity('road_taxes')->causedBy($by)->performedOn($subject)->event($event)->withProperties($props)->log($text);
    }
}
