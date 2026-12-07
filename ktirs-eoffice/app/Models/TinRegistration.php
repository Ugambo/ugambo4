<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use App\Enums\TaxpayerType;
use App\Models\Concerns\StoresPlainDates;
use App\Support\WorkingDays;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request for a TIN: checked at the desk, sent to the TIN system, and added to the register when the TIN is issued. */
class TinRegistration extends Model
{
    use StoresPlainDates;

    /** The checks before a request is sent for a TIN; "registration" applies to all but individuals. */
    public const CHECKS = [
        'form' => 'Registration form complete and signed',
        'identity' => 'Identity of the applicant or contact person confirmed (ID card, passport or driver\'s licence)',
        'registration' => 'Registration papers seen (CAC certificate, business name, or the MDA\'s letter)',
        'address' => 'Address confirmed (utility bill, tenancy or a visit)',
        'photo' => 'Passport photograph and signature taken',
    ];

    protected array $plainDates = ['received_on', 'submitted_on', 'issued_on'];

    protected $fillable = [
        'number', 'received_on', 'type', 'name', 'rc_number', 'phone', 'email', 'address', 'business_nature', 'contact_person',
        'revenue_centre_id', 'tax_office_id', 'checks', 'status', 'query_note', 'submitted_on', 'tin', 'issued_on', 'taxpayer_id',
        'rejection_reason', 'decided_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date', 'submitted_on' => 'date', 'issued_on' => 'date', 'checks' => 'array',
            'type' => TaxpayerType::class, 'status' => RegistrationStatus::class,
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function taxOffice(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'tax_office_id');
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, RegistrationStatus::open()));
    }

    /** @return array<string, string> the checks that apply to this kind of applicant */
    public static function checksFor(TaxpayerType $type): array
    {
        return $type === TaxpayerType::Individual ? array_diff_key(self::CHECKS, ['registration' => true]) : self::CHECKS;
    }

    public function allChecked(): bool
    {
        return collect(self::checksFor($this->type))->keys()->every(fn ($k) => ! empty(($this->checks ?? [])[$k]));
    }

    public function dueOn(): CarbonInterface
    {
        return WorkingDays::add($this->received_on, (int) Setting::get('registration_days', 3));
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->dueOn()->lt(today());
    }

    public function officeName(): string
    {
        return $this->office?->name ?? 'Taxpayer Service (HQ)';
    }
}
