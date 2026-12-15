<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An entry in a directive's history: a note, progress, a report of work done (with evidence), its acceptance or return. */
class DirectiveUpdate extends Model
{
    protected $guarded = ['id'];

    public function directive(): BelongsTo
    {
        return $this->belongsTo(Directive::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DirectiveAssignment::class, 'directive_assignment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function label(): string
    {
        return match ($this->kind) {
            'issued' => 'Issued',
            'added' => 'Officer added',
            'acknowledged' => 'Acknowledged',
            'progress' => 'Progress',
            'submitted' => 'Reported done',
            'returned' => 'Returned for more work',
            'accepted' => 'Accepted',
            'extended' => 'Due date changed',
            'closed' => 'Closed',
            'withdrawn' => 'Withdrawn',
            'delegated' => 'Passed on as a task',
            default => 'Note',
        };
    }
}
