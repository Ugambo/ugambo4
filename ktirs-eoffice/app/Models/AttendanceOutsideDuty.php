<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Official duty away from the office (a visit, a meeting, fieldwork), confirmed by the officer's head. */
class AttendanceOutsideDuty extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['starts_on', 'ends_on'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmer_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopeCovering(Builder $query, string $date): Builder
    {
        return $query->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Waiting for the head to confirm',
            'confirmed' => 'Confirmed',
            'declined' => 'Not confirmed',
            default => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this->status) {
            'pending' => 'bg-gold-100 text-gold-900',
            'confirmed' => 'bg-brand-100 text-brand-800',
            'declined' => 'bg-red-100 text-red-800',
            default => 'bg-gray-200 text-gray-600',
        };
    }

    public function datesLabel(): string
    {
        return $this->starts_on->equalTo($this->ends_on) ? $this->starts_on->format('j M Y') : $this->starts_on->format('j M').' – '.$this->ends_on->format('j M Y');
    }
}
