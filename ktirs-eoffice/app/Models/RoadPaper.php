<?php

namespace App\Models;

use App\Casts\RoadListCast;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A paper or permit issued, with the fee paid for it (as seen on the receipt). */
class RoadPaper extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['issued_on', 'expires_on'];

    protected $fillable = [
        'number', 'kind', 'vehicle_id', 'holder_name', 'holder_phone', 'issued_on', 'expires_on', 'amount', 'receipt_reference',
        'revenue_centre_id', 'road_agent_id', 'meta', 'note', 'source', 'issued_by',
    ];

    protected function casts(): array
    {
        return ['kind' => RoadListCast::class.':paper', 'issued_on' => 'date', 'expires_on' => 'date', 'amount' => 'decimal:2', 'meta' => 'array', 'cancelled_at' => 'datetime'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(RoadAgent::class, 'road_agent_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** Not cancelled: what counts in collections. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }
}
