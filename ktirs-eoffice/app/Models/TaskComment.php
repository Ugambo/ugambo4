<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An entry on a task: a comment, progress, a report of work done (with evidence), review. */
class TaskComment extends Model
{
    protected $guarded = ['id'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function label(): ?string
    {
        return match ($this->kind) {
            'created' => 'Given',
            'started' => 'Started',
            'progress' => 'Progress',
            'submitted' => 'Reported done',
            'returned' => 'Returned for more work',
            'accepted' => 'Accepted as done',
            'done' => 'Done',
            'reopened' => 'Reopened',
            'reassigned' => 'Given to someone else',
            'changed' => 'Changed',
            'cancelled' => 'Cancelled',
            default => null,
        };
    }
}
