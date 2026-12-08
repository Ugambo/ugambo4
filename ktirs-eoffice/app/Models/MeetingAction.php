<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An action point from a meeting's decision: who does it and by when. It is live (the owner is told
 * and reminded) once the meeting's minutes are approved.
 */
class MeetingAction extends Model
{
    use StoresPlainDates;

    public const OPEN = 'open';

    public const DONE = 'done';

    protected array $plainDates = ['due_on'];

    protected $fillable = ['meeting_id', 'agenda_item_id', 'description', 'owner_id', 'due_on', 'status', 'done_at', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime'];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AgendaItem::class, 'agenda_item_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(MeetingActionUpdate::class)->orderBy('id');
    }

    /** Actions whose minutes are approved. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereHas('meeting', fn ($m) => $m->where('status', MeetingStatus::Approved->value));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::OPEN);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->where('due_on', '<', today()->toDateString());
    }

    public function isDone(): bool
    {
        return $this->status === self::DONE;
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_on->lt(today());
    }

    public function doneOnTime(): bool
    {
        return $this->isDone() && $this->done_at && $this->done_at->copy()->startOfDay()->lte($this->due_on);
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->isDone() => 'Done '.$this->done_at?->format('j M Y'),
            $this->isOverdue() => 'Overdue since '.$this->due_on->format('j M'),
            default => 'Due '.$this->due_on->format('j M Y'),
        };
    }

    public function stateClasses(): string
    {
        return match (true) {
            $this->isDone() => 'bg-brand-100 text-brand-800',
            $this->isOverdue() => 'bg-red-100 text-red-800',
            default => 'bg-blue-100 text-blue-800',
        };
    }
}
