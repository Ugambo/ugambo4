<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bank lodgement of a day's road tax collections by an office (or one of its agents). */
class RoadLodgement extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['collection_date', 'banked_on'];

    protected $fillable = ['revenue_centre_id', 'road_agent_id', 'collection_date', 'banked_on', 'bank', 'reference', 'amount', 'source', 'recorded_by'];

    protected function casts(): array
    {
        return ['collection_date' => 'date', 'banked_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(RoadAgent::class, 'road_agent_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
