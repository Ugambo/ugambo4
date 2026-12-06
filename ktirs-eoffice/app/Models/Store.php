<?php

namespace App\Models;

use App\Enums\Rank;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A store (Main Store, Stationery Store, Plate Store…). Its keeper is told of
 * approved requisitions; the Director of its directorate (or the EC) approves
 * its adjustments and count differences.
 */
class Store extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'code', 'location', 'directorate_id', 'keeper_id', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('stores')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function keeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'keeper_id');
    }

    public function levels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(StockVoucher::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Who approves adjustments and count differences: the store's Director, else the EC. */
    public function approver(): ?User
    {
        return $this->directorate?->head ?? User::active()->where('rank', Rank::ExecutiveChairman->value)->first();
    }

    public function stockValue(): float
    {
        return (float) $this->levels()->selectRaw('sum(quantity * average_cost) as v')->value('v');
    }

    /** @return array<int, string> */
    public static function options(bool $activeOnly = true): array
    {
        return self::query()->when($activeOnly, fn ($q) => $q->active())->orderBy('name')->pluck('name', 'id')->all();
    }
}
