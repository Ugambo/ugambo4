<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    protected $fillable = ['code', 'name', 'days_junior', 'days_senior', 'working_days', 'gender', 'requires_document', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['working_days' => 'boolean', 'requires_document' => 'boolean', 'is_active' => 'boolean'];
    }

    public function records(): HasMany
    {
        return $this->hasMany(LeaveRecord::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort')->orderBy('name');
    }

    /** Yearly entitlement for this person, or null when there is no fixed limit. */
    public function entitlementFor(StaffRecord $staff): ?int
    {
        $days = $staff->isSenior() ? $this->days_senior : $this->days_junior;

        return $days > 0 ? $days : null;
    }

    public function allows(StaffRecord $staff): bool
    {
        return ! $this->gender || $this->gender === $staff->gender;
    }

    public function describeEntitlement(): string
    {
        if (! $this->days_junior && ! $this->days_senior) {
            return 'As approved';
        }
        $unit = $this->working_days ? 'working days' : 'calendar days';

        return $this->days_junior === $this->days_senior
            ? "{$this->days_junior} {$unit}"
            : "{$this->days_junior} / {$this->days_senior} {$unit} (junior / senior)";
    }
}
