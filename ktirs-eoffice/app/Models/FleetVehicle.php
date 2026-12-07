<?php

namespace App\Models;

use App\Enums\FleetDisposal;
use App\Enums\FleetKind;
use App\Enums\FleetStatus;
use App\Enums\FuelType;
use App\Models\Concerns\StoresPlainDates;
use App\Support\ExpiryState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A vehicle in the Service's own fleet: its papers, where it is attached, its driver, and its history. */
class FleetVehicle extends Model
{
    use StoresPlainDates;

    /** Papers every vehicle must carry: column => label. */
    public const PAPERS = [
        'insurance_expires_on' => 'Insurance',
        'licence_expires_on' => 'Vehicle licence',
        'roadworthiness_expires_on' => 'Roadworthiness',
    ];

    protected array $plainDates = ['acquired_on', 'insurance_expires_on', 'licence_expires_on', 'roadworthiness_expires_on', 'next_service_on', 'disposed_on'];

    protected $fillable = [
        'fleet_no', 'plate_number', 'kind', 'make', 'model', 'year', 'colour', 'chassis_number', 'engine_number', 'fuel_type', 'seats', 'acquired_on', 'cost',
        'status', 'directorate_id', 'department_id', 'assigned_user_id', 'driver_id', 'odometer', 'insurance_expires_on', 'licence_expires_on', 'roadworthiness_expires_on',
        'next_service_km', 'next_service_on', 'grounded_reason', 'disposed_on', 'disposal_method', 'disposal_note', 'disposed_by', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'date', 'insurance_expires_on' => 'date', 'licence_expires_on' => 'date', 'roadworthiness_expires_on' => 'date',
            'next_service_on' => 'date', 'disposed_on' => 'date', 'cost' => 'decimal:2', 'odometer' => 'integer', 'next_service_km' => 'integer',
            'year' => 'integer', 'seats' => 'integer',
            'kind' => FleetKind::class, 'status' => FleetStatus::class, 'fuel_type' => FuelType::class, 'disposal_method' => FleetDisposal::class,
        ];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The officer whose official vehicle it is. */
    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function disposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FleetVehicleEvent::class)->orderBy('id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(TripRequest::class)->latest('departs_at');
    }

    public function fuel(): HasMany
    {
        return $this->hasMany(FleetFuel::class)->latest('filled_on')->latest('id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(FleetJob::class)->latest('opened_on')->latest('id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', '!=', FleetStatus::Disposed->value);
    }

    /** On the road (can be given a trip, if its papers are in order). */
    public function scopeAvailable($query)
    {
        return $query->where('status', FleetStatus::Active->value);
    }

    public function label(): string
    {
        return $this->plate_number.' — '.trim($this->make.' '.$this->model);
    }

    public function attachedTo(): string
    {
        return $this->department?->name ?? $this->directorate?->name ?? ($this->officer ? ($this->officer->designation ?: 'Executive office') : 'Transport pool');
    }

    /** Papers that have expired (by label). @return string[] */
    public function expiredPapers(): array
    {
        return collect(self::PAPERS)->filter(fn ($label, $col) => ExpiryState::of($this->{$col}) === 'expired')->values()->all();
    }

    /** Papers expiring within the notice period, or expired. @return string[] */
    public function papersToRenew(): array
    {
        return collect(self::PAPERS)->filter(fn ($label, $col) => in_array(ExpiryState::of($this->{$col}), ['expired', 'expiring'], true))->values()->all();
    }

    /** The service is due (by date or kilometres, within the notice in the settings) or past due. */
    public function serviceDue(): bool
    {
        $byDate = $this->next_service_on && $this->next_service_on->lte(today()->addDays((int) Setting::get('transport_service_notice_days', 14)));
        $byKm = $this->next_service_km && $this->odometer >= $this->next_service_km - (int) Setting::get('transport_service_notice_km', 500);

        return $byDate || $byKm;
    }

    public function serviceOverdue(): bool
    {
        return ($this->next_service_on && $this->next_service_on->lt(today())) || ($this->next_service_km && $this->odometer >= $this->next_service_km);
    }

    public function serviceLabel(): string
    {
        $parts = array_filter([
            $this->next_service_km ? number_format($this->next_service_km).' km' : null,
            $this->next_service_on?->format('j M Y'),
        ]);

        return $parts ? 'Next service at '.implode(' or by ', $parts) : 'No service scheduled';
    }

    /** Years since it was acquired (or since its model year). */
    public function age(): ?float
    {
        if ($this->acquired_on) {
            return round($this->acquired_on->diffInDays(today()) / 365.25, 1);
        }

        return $this->year ? (float) (today()->year - $this->year) : null;
    }
}
