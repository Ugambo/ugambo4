<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in following up a reply: opened, chased, due date changed, given to someone else, answered, closed. */
class ReplyTrackerEvent extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = [
        'opened' => 'Opened', 'chased' => 'Chased', 'due_changed' => 'Due date changed', 'reassigned' => 'Given to someone else',
        'note' => 'Note', 'answered' => 'Answered', 'closed' => 'Closed', 'reopened' => 'Reopened',
    ];

    protected $fillable = ['reply_tracker_id', 'kind', 'body', 'user_id'];

    public function tracker(): BelongsTo
    {
        return $this->belongsTo(ReplyTracker::class, 'reply_tracker_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }
}
