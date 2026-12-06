<?php

namespace App\Models;

use App\Enums\StockCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** An item in the stores catalogue, e.g. STN-001 A4 paper (ream). */
class StockItem extends Model
{
    use LogsActivity;

    protected $fillable = ['code', 'name', 'category', 'unit', 'reorder_level', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['category' => StockCategory::class, 'reorder_level' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('stores')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function levels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->where(fn ($q) => $q->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"));
    }

    public function totalQuantity(): float
    {
        return (float) $this->levels->sum('quantity');
    }

    public function label(): string
    {
        return $this->code.' '.$this->name;
    }
}
