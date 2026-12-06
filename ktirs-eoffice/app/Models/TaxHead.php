<?php

namespace App\Models;

use App\Enums\TaxCategory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A revenue line on returns and targets: PAYE, Direct Assessment, Road Taxes… */
class TaxHead extends Model
{
    use LogsActivity;

    protected $fillable = ['code', 'name', 'category', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['category' => TaxCategory::class, 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('revenue');
    }
}
