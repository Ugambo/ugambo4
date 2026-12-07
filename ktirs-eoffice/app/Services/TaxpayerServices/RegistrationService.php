<?php

namespace App\Services\TaxpayerServices;

use App\Enums\RegistrationStatus;
use App\Enums\TaxpayerType;
use App\Models\RevenueCentre;
use App\Models\Taxpayer;
use App\Models\TinRegistration;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ReferenceNumber;
use App\Support\TaxAdminAccess;
use App\Support\TaxpayerServiceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * TIN registration: the request is received at the desk; the officer checks the papers (or queries
 * the applicant), sends it for a TIN, and records the TIN when it is issued. The taxpayer is then
 * added to the register, kept by the tax office chosen, and that office's tax officers are told.
 * The TIN itself is issued outside the e-Office (the State's or the national TIN system).
 */
class RegistrationService
{
    public function receive(array $data, User $by): TinRegistration
    {
        $office = ($data['revenue_centre_id'] ?? null) ? (int) $data['revenue_centre_id'] : null;
        $this->mustWork($by, $office);
        $on = CarbonImmutable::parse($data['received_on']);
        if ($on->isAfter(today())) {
            throw ValidationException::withMessages(['received_on' => 'The date cannot be in the future.']);
        }
        if (! RevenueCentre::active()->whereKey($data['tax_office_id'])->exists()) {
            throw ValidationException::withMessages(['tax_office_id' => 'Choose an active tax office.']);
        }
        $rc = isset($data['rc_number']) && trim((string) $data['rc_number']) !== '' ? mb_strtoupper(trim($data['rc_number'])) : null;
        if ($rc && TinRegistration::open()->where('rc_number', $rc)->exists()) {
            throw ValidationException::withMessages(['rc_number' => 'A request for this registration number is already being processed.']);
        }
        if ($rc && ($tp = Taxpayer::where('rc_number', $rc)->first())) {
            throw ValidationException::withMessages(['rc_number' => 'This registration number is already on the register: '.$tp->label().'.']);
        }

        $reg = TinRegistration::create([
            'number' => ReferenceNumber::taxpayerService('REG'), 'received_on' => $on, 'type' => TaxpayerType::from($data['type']), 'name' => trim($data['name']),
            'rc_number' => $rc, 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null, 'address' => $data['address'] ?? null,
            'business_nature' => $data['business_nature'] ?? null, 'contact_person' => $data['contact_person'] ?? null,
            'revenue_centre_id' => $office, 'tax_office_id' => (int) $data['tax_office_id'], 'checks' => [], 'status' => RegistrationStatus::Received, 'created_by' => $by->id,
        ]);
        activity('taxpayer_service')->causedBy($by)->performedOn($reg)->event('registration_received')->log('Received TIN request '.$reg->number.' from '.$reg->name);

        return $reg;
    }

    /** Taxpayers on the register who may be the same applicant (same phone, registration number or a similar name). */
    public function possibleDuplicates(TinRegistration $reg): Collection
    {
        $words = collect(preg_split('/\s+/', mb_strtolower($reg->name)))->filter(fn ($w) => mb_strlen($w) > 3 && ! in_array($w, ['limited', 'nigeria', 'company', 'enterprises', 'ventures'], true))->take(2);

        return Taxpayer::query()->where(function ($q) use ($reg, $words) {
            $q->whereRaw('1 = 0');
            if ($reg->phone) {
                $q->orWhere('phone', $reg->phone);
            }
            if ($reg->rc_number) {
                $q->orWhere('rc_number', $reg->rc_number);
            }
            if ($words->isNotEmpty()) {
                $q->orWhere(fn ($w) => $words->each(fn ($word) => $w->where('name', 'like', '%'.$word.'%')));
            }
        })->when($reg->taxpayer_id, fn ($q) => $q->whereKeyNot($reg->taxpayer_id))->limit(5)->get();
    }

    public function saveChecks(TinRegistration $reg, array $checks, User $by): void
    {
        $this->mustWork($by, $reg->revenue_centre_id);
        $this->mustBeBefore($reg, [RegistrationStatus::Received, RegistrationStatus::Query], 'checks');
        $reg->forceFill(['checks' => collect(TinRegistration::checksFor($reg->type))->keys()->mapWithKeys(fn ($k) => [$k => ! empty($checks[$k])])->all()])->save();
    }

    public function query(TinRegistration $reg, string $note, User $by): void
    {
        $this->mustWork($by, $reg->revenue_centre_id);
        $this->mustBeBefore($reg, [RegistrationStatus::Received, RegistrationStatus::Query], 'query_note');
        $reg->forceFill(['status' => RegistrationStatus::Query, 'query_note' => $note])->save();
        activity('taxpayer_service')->causedBy($by)->performedOn($reg)->event('registration_queried')->log('Queried TIN request '.$reg->number.': '.$note);
    }

    /** Every check ticked: sent to the TIN system. */
    public function submit(TinRegistration $reg, User $by): void
    {
        $this->mustWork($by, $reg->revenue_centre_id);
        $this->mustBeBefore($reg, [RegistrationStatus::Received, RegistrationStatus::Query], 'checks');
        if (! $reg->allChecked()) {
            throw ValidationException::withMessages(['checks' => 'Tick every check (and save them) before sending the request for a TIN.']);
        }
        $reg->forceFill(['status' => RegistrationStatus::Submitted, 'submitted_on' => today()])->save();
        activity('taxpayer_service')->causedBy($by)->performedOn($reg)->event('registration_submitted')->log('Sent TIN request '.$reg->number.' for a TIN');
    }

    /** The TIN is issued: record it and add the taxpayer to the register. */
    public function issue(TinRegistration $reg, string $tin, string $issuedOn, User $by): Taxpayer
    {
        $this->mustWork($by, $reg->revenue_centre_id);
        $this->mustBeBefore($reg, [RegistrationStatus::Submitted], 'tin');
        $tin = mb_strtoupper(trim($tin));
        $on = CarbonImmutable::parse($issuedOn);
        if ($on->isAfter(today()) || $on->lt($reg->received_on)) {
            throw ValidationException::withMessages(['issued_on' => 'The date must be between the request and today.']);
        }
        if (Taxpayer::where('tin', $tin)->exists()) {
            throw ValidationException::withMessages(['tin' => 'This TIN is already on the register.']);
        }

        $taxpayer = DB::transaction(function () use ($reg, $tin, $on, $by) {
            $taxpayer = Taxpayer::create([
                'tin' => $tin, 'name' => $reg->name, 'type' => $reg->type, 'phone' => $reg->phone, 'email' => $reg->email, 'address' => $reg->address,
                'rc_number' => $reg->rc_number, 'revenue_centre_id' => $reg->tax_office_id, 'created_by' => $by->id,
                'note' => trim('Registered through '.$reg->number.'. '.($reg->business_nature ? 'Business: '.$reg->business_nature.'. ' : '').($reg->contact_person ? 'Contact: '.$reg->contact_person.'.' : '')),
            ]);
            $reg->forceFill(['status' => RegistrationStatus::Issued, 'tin' => $tin, 'issued_on' => $on, 'taxpayer_id' => $taxpayer->id, 'decided_by' => $by->id])->save();

            return $taxpayer;
        });
        activity('taxpayer_service')->causedBy($by)->performedOn($reg)->event('tin_issued')->log('Recorded TIN '.$tin.' for '.$reg->name.' and added them to the register');
        Notification::send(TaxAdminAccess::peopleAt($reg->tax_office_id)->reject(fn ($u) => $u->is($by)), new OfficeNotice(
            'New taxpayer registered: '.$taxpayer->name, 'TIN '.$tin.', kept by '.$reg->taxOffice->name.'.', 'tax-admin.taxpayers.show', [$taxpayer->id], 'Taxpayer Service',
        ));

        return $taxpayer;
    }

    public function reject(TinRegistration $reg, string $reason, User $by): void
    {
        $this->mustWork($by, $reg->revenue_centre_id);
        if (! $reg->status->isOpen()) {
            throw ValidationException::withMessages(['rejection_reason' => 'This request is already '.mb_strtolower($reg->status->label()).'.']);
        }
        $reg->forceFill(['status' => RegistrationStatus::Rejected, 'rejection_reason' => $reason, 'decided_by' => $by->id])->save();
        activity('taxpayer_service')->causedBy($by)->performedOn($reg)->event('registration_rejected')->log('Rejected TIN request '.$reg->number.': '.$reason);
    }

    private function mustWork(User $by, ?int $office): void
    {
        if (! TaxpayerServiceAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on the taxpayer service desk at this office.');
        }
    }

    /** @param  RegistrationStatus[]  $allowed */
    private function mustBeBefore(TinRegistration $reg, array $allowed, string $field): void
    {
        if (! in_array($reg->status, $allowed, true)) {
            throw ValidationException::withMessages([$field => 'This request is '.mb_strtolower($reg->status->label()).'.']);
        }
    }
}
