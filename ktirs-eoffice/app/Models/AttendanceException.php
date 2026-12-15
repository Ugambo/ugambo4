<?php

namespace App\Models;

use App\Enums\AttendanceExceptionKind;
use App\Enums\AttendanceResolution;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lateness, leaving early, an absence or a missing clock-out: explained by the officer, resolved by HR. */
class AttendanceException extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['work_date', 'explain_by'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'work_date' => 'date', 'explain_by' => 'date', 'explained_at' => 'datetime', 'resolved_at' => 'datetime', 'reminded_at' => 'datetime',
            'kind' => AttendanceExceptionKind::class, 'resolution' => AttendanceResolution::class,
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(AttendanceDay::class, 'attendance_day_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->where('status', '!=', 'resolved');
    }

    public function isResolved(): bool
    {
        return $this->status === 'resolved';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'open' => $this->explain_by && $this->explain_by->lt(today()) ? 'No explanation given' : 'Waiting for an explanation',
            'explained' => 'Explained: HR to decide',
            default => $this->resolution?->label() ?? 'Resolved',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this->status) {
            'open' => 'bg-gold-100 text-gold-900',
            'explained' => 'bg-sky-100 text-sky-800',
            default => $this->resolution?->clears() ? 'bg-brand-100 text-brand-800' : 'bg-gray-200 text-gray-700',
        };
    }

    public function detail(): string
    {
        return $this->kind->label().($this->minutes ? ' ('.$this->minutes.' min)' : '');
    }
}
