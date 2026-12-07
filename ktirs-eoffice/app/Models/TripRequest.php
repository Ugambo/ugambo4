<?php

namespace App\Models;

use App\Enums\TripStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A request for an official vehicle: approved by the requester's head, then given a vehicle and driver. */
class TripRequest extends Model
{
    protected $fillable = [
        'number', 'requester_id', 'directorate_id', 'department_id', 'purpose', 'destination', 'departs_at', 'returns_at', 'passengers', 'passenger_names',
        'status', 'approver_id', 'decided_by', 'decided_at', 'decision_note', 'fleet_vehicle_id', 'driver_id', 'allocated_by', 'allocated_at', 'allocation_note',
        'odometer_out', 'odometer_in', 'returned_at', 'completion_note', 'completed_by', 'cancel_reason', 'cancelled_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'departs_at' => 'datetime', 'returns_at' => 'datetime', 'decided_at' => 'datetime', 'allocated_at' => 'datetime', 'returned_at' => 'datetime',
            'passengers' => 'integer', 'odometer_out' => 'integer', 'odometer_in' => 'integer', 'status' => TripStatus::class,
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'fleet_vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fuel(): HasMany
    {
        return $this->hasMany(FleetFuel::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, TripStatus::open()));
    }

    /** Allocated trips whose time overlaps [$from, $to). */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->where('status', TripStatus::Allocated->value)->where('departs_at', '<', $to)->where('returns_at', '>', $from);
    }

    /** Allocated, and the vehicle should be back by now. */
    public function isOverdueReturn(): bool
    {
        return $this->status === TripStatus::Allocated && $this->returns_at->isPast();
    }

    public function km(): ?int
    {
        return $this->odometer_in !== null && $this->odometer_out !== null ? max(0, $this->odometer_in - $this->odometer_out) : null;
    }

    public function unitName(): string
    {
        return $this->department?->name ?? $this->directorate?->name ?? 'Executive Chairman\'s office';
    }

    public function period(): string
    {
        $from = $this->departs_at;
        $to = $this->returns_at;

        return $from->isSameDay($to)
            ? $from->format('D j M Y, g:i a').' – '.$to->format('g:i a')
            : $from->format('D j M Y, g:i a').' – '.$to->format('D j M Y, g:i a');
    }
}
