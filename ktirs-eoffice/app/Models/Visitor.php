<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One visit to the EC's or an ED's office, signed in by the P.A. */
class Visitor extends Model
{
    public const OUTCOMES = [
        'waiting' => 'Waiting',
        'seen' => 'Seen',
        'referred' => 'Sent to another officer',
        'left' => 'Left without being seen',
    ];

    protected $fillable = ['office_id', 'name', 'organisation', 'phone', 'purpose', 'tag_no', 'diary_entry_id', 'arrived_at', 'outcome',
        'referred_to', 'note', 'left_at', 'logged_by'];

    protected function casts(): array
    {
        return ['arrived_at' => 'datetime', 'left_at' => 'datetime'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(User::class, 'office_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(DiaryEntry::class, 'diary_entry_id');
    }

    public function referredTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_to');
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('outcome', 'waiting');
    }

    /** Still in the building: arrived and not signed out. */
    public function scopeIn(Builder $query): Builder
    {
        return $query->whereNull('left_at');
    }

    public function outcomeLabel(): string
    {
        return $this->outcome === 'referred' && $this->referredTo ? 'Sent to '.$this->referredTo->name : (self::OUTCOMES[$this->outcome] ?? $this->outcome);
    }

    public function outcomeClasses(): string
    {
        return match ($this->outcome) {
            'waiting' => 'bg-amber-100 text-amber-800',
            'seen' => 'bg-green-100 text-green-800',
            'referred' => 'bg-blue-100 text-blue-800',
            default => 'bg-gray-100 text-gray-700',
        };
    }
}
