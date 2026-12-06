<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An office that sends a monthly collection return and has a target: an Area
 * Revenue Office (department_id = the office unit) or a revenue department at
 * headquarters (department_id null; directorate_id = the department).
 */
class RevenueCentre extends Model
{
    use LogsActivity;

    protected $fillable = ['code', 'name', 'directorate_id', 'department_id', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** The department (Director-led) it belongs to. */
    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    /** The Area Revenue Office unit, if it is one. */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(RevenueReturn::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(RevenueTarget::class);
    }

    public function isAreaOffice(): bool
    {
        return $this->department_id !== null;
    }

    /** Who certifies and submits its return: the Area Revenue Controller, or the Director (also when the Controller's post is vacant). */
    public function submitter(): ?User
    {
        $head = $this->isAreaOffice() ? $this->unit?->head : null;

        return $head?->is_active ? $head : ($this->directorate?->head?->is_active ? $this->directorate->head : null);
    }

    /** Who verifies an area office's return before Revenue Accounting: the Director of its department (Field Operations). */
    public function verifier(): ?User
    {
        return $this->isAreaOffice() && $this->directorate?->head?->is_active ? $this->directorate->head : null;
    }

    /** Whether $user works in this office (desks included) and may prepare its return. */
    public function hasMember(User $user): bool
    {
        if ((int) $user->directorate_id !== (int) $this->directorate_id) {
            return false;
        }
        if (! $this->isAreaOffice()) {
            return true;
        }
        $user->loadMissing('department');

        return in_array($this->department_id, [$user->department_id, $user->department?->parent_id], true);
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
