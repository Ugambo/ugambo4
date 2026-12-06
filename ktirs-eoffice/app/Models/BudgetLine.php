<?php

namespace App\Models;

use App\Enums\BudgetCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A line of the budget: an economic code (e.g. 22020101 Local travel) held by
 * one department, or agency-wide when directorate_id is null.
 */
class BudgetLine extends Model
{
    use LogsActivity;

    protected $fillable = ['code', 'name', 'category', 'directorate_id', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['category' => BudgetCategory::class, 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** The department that holds the line; null = agency-wide. */
    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BudgetAllocation::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(BudgetAdjustment::class)->orderBy('id');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** "22020101 Local travel (FAD)" */
    public function label(): string
    {
        return $this->code.' '.$this->name.' ('.($this->directorate?->abbreviation ?? 'agency-wide').')';
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('category')->orderBy('code')->orderBy('sort_order');
    }

    /** Lines a department may charge: its own and the agency-wide ones. */
    public function scopeForDirectorate($query, ?int $directorateId)
    {
        return $query->where(fn ($q) => $q->whereNull('directorate_id')->when($directorateId, fn ($w) => $w->orWhere('directorate_id', $directorateId)));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('finance');
    }
}
