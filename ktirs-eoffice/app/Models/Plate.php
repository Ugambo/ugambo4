<?php

namespace App\Models;

use App\Enums\PlateCategory;
use App\Enums\PlateStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One number plate: in stock at headquarters or an office, issued to a vehicle, damaged or lost. */
class Plate extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['issued_on', 'sent_on'];

    protected $fillable = ['number', 'category', 'plate_batch_id', 'revenue_centre_id', 'status', 'vehicle_id', 'issued_on', 'sent_on', 'note'];

    protected function casts(): array
    {
        return ['category' => PlateCategory::class, 'status' => PlateStatus::class, 'issued_on' => 'date', 'sent_on' => 'date'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PlateBatch::class, 'plate_batch_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('status', PlateStatus::InStock->value);
    }

    /** Where it is held: an office, or headquarters. */
    public function placeLabel(): string
    {
        return $this->office?->name ?? 'Headquarters';
    }
}
