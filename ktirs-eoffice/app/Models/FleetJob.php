<?php

namespace App\Models;

use App\Enums\MaintenanceKind;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A maintenance job on a vehicle: a service, a repair, tyres, an accident… */
class FleetJob extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['opened_on', 'closed_on'];

    protected $fillable = [
        'number', 'fleet_vehicle_id', 'kind', 'description', 'workshop', 'opened_on', 'closed_on', 'odometer', 'off_road', 'cost', 'work_done', 'payment_ref',
        'status', 'recorded_by', 'closed_by',
    ];

    protected function casts(): array
    {
        return ['opened_on' => 'date', 'closed_on' => 'date', 'odometer' => 'integer', 'off_road' => 'boolean', 'cost' => 'decimal:2', 'kind' => MaintenanceKind::class];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'fleet_vehicle_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Days in the workshop (to today while open). */
    public function days(): int
    {
        return (int) $this->opened_on->diffInDays($this->closed_on ?? today());
    }
}
