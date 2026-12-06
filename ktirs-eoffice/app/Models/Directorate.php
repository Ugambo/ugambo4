<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A KTIRS Department (e.g. Personal Income Tax), led by a Director. Shown to
 * users as a "Department"; the table keeps its original name. It belongs to a
 * Directorate (ExecutiveDirectorate) whose ED supervises it, or to none: then
 * it is a unit of the Executive Chairman's office and reports to the EC.
 */
class Directorate extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'executive_directorate_id', 'name', 'abbreviation', 'description', 'head_user_id', 'supervising_ed_id', 'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        // The supervising ED follows the Directorate's ED
        static::saving(function (self $d) {
            if ($d->executive_directorate_id) {
                if ($d->isDirty('executive_directorate_id') || ! $d->exists) {
                    $d->supervising_ed_id = ExecutiveDirectorate::whereKey($d->executive_directorate_id)->value('ed_user_id');
                }
            } elseif ($d->isDirty('executive_directorate_id')) {
                $d->supervising_ed_id = null;
            }
        });
    }

    public function executiveDirectorate(): BelongsTo
    {
        return $this->belongsTo(ExecutiveDirectorate::class);
    }

    /** True for a unit of the Executive Chairman's office (no Directorate above it). */
    public function reportsToEc(): bool
    {
        return ! $this->executive_directorate_id && ! $this->supervising_ed_id;
    }

    /** Units directly under this department (not desks inside an area office). */
    public function topUnits(): HasMany
    {
        return $this->hasMany(Department::class)->whereNull('parent_id')->orderBy('name');
    }

    /** "Personal Income Tax (PITD)" */
    public function label(): string
    {
        return $this->name.' ('.$this->abbreviation.')';
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class)->orderBy('name');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** The Director who heads this directorate. */
    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    /** The Executive Director this directorate reports to. */
    public function supervisingEd(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervising_ed_id');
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
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('admin');
    }
}
