<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fuel bought for a vehicle. */
class FleetFuel extends Model
{
    use StoresPlainDates;

    protected $table = 'fleet_fuel';

    protected array $plainDates = ['filled_on'];

    protected $fillable = ['fleet_vehicle_id', 'filled_on', 'litres', 'amount', 'odometer', 'station', 'receipt_no', 'driver_id', 'trip_request_id', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return ['filled_on' => 'date', 'litres' => 'decimal:2', 'amount' => 'decimal:2', 'odometer' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'fleet_vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(TripRequest::class, 'trip_request_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function pricePerLitre(): ?float
    {
        return (float) $this->litres > 0 ? round((float) $this->amount / (float) $this->litres, 2) : null;
    }
}
