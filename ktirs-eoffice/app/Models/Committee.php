<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A body that meets: the Executive Management Committee, the management meeting, a directorate's meeting. */
class Committee extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'code', 'description', 'chair_id', 'secretary_id', 'file_id', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('meetings')->logOnly(['name', 'code', 'chair_id', 'secretary_id', 'file_id', 'is_active'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function chair(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chair_id');
    }

    public function secretary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'secretary_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(OfficeFile::class, 'file_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'committee_members')->withTimestamps()->orderBy('name');
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class)->orderByDesc('starts_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Chair, secretary and members, once each. */
    public function everyoneIds(): array
    {
        return collect([$this->chair_id, $this->secretary_id])->merge($this->members->pluck('id'))->unique()->values()->all();
    }

    public function runs(User $user): bool
    {
        return in_array($user->id, [$this->chair_id, $this->secretary_id], true);
    }
}
