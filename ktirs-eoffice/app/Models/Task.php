<?php

namespace App\Models;

use App\Enums\TaskStatus;
use App\Enums\Urgency;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Work given to one officer (or kept for oneself), with progress, comments, evidence and review by whoever gave it. */
class Task extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['starts_on', 'due_on'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'due_on' => 'date', 'submitted_at' => 'datetime', 'completed_at' => 'datetime', 'reminded_at' => 'datetime',
            'status' => TaskStatus::class, 'urgency' => Urgency::class,
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function directiveAssignment(): BelongsTo
    {
        return $this->belongsTo(DirectiveAssignment::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [TaskStatus::Todo->value, TaskStatus::InProgress->value, TaskStatus::Review->value]);
    }

    /** Kept for oneself: no review, done when the officer says so. */
    public function isPersonal(): bool
    {
        return $this->assigned_to === $this->assigned_by;
    }

    public function isOverdue(): bool
    {
        return $this->due_on && in_array($this->status, [TaskStatus::Todo, TaskStatus::InProgress], true) && $this->due_on->lt(today());
    }

    public function doneOnTime(): ?bool
    {
        return $this->status === TaskStatus::Done && $this->due_on ? $this->completed_at?->toDateString() <= $this->due_on->toDateString() : null;
    }
}
