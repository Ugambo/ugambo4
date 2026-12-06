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
 * A KTIRS Directorate (e.g. Revenue Operations), led by an Executive Director.
 * Its departments are the Director-led units in the "directorates" table; each
 * keeps supervising_ed_id in step with this directorate's ED.
 */
class ExecutiveDirectorate extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'abbreviation', 'description', 'ed_user_id', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(function (self $ed) {
            if ($ed->wasChanged('ed_user_id') || $ed->wasRecentlyCreated) {
                Directorate::where('executive_directorate_id', $ed->id)->get()
                    ->each(fn (Directorate $d) => $d->update(['supervising_ed_id' => $ed->ed_user_id]));
            }
        });
    }

    /** The Executive Director who leads it. */
    public function ed(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ed_user_id');
    }

    /** Its departments (Director-led). */
    public function departments(): HasMany
    {
        return $this->hasMany(Directorate::class)->orderBy('sort_order')->orderBy('name');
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
