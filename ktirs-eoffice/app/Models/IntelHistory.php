<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a case's history: every action, and every time someone opened it. */
class IntelHistory extends Model
{
    protected $table = 'intel_history';

    protected $guarded = ['id'];

    public function intelCase(): BelongsTo
    {
        return $this->belongsTo(IntelCase::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return match ($this->action) {
            'opened' => 'Case opened',
            'viewed' => 'Opened the case',
            'printed' => 'Printed the case brief',
            'changed' => 'Details changed',
            'started' => 'Investigation started',
            'for_review' => 'Sent for review',
            'returned' => 'Returned for more work',
            'shelved' => 'Shelved',
            'resumed' => 'Resumed',
            'closed' => 'Closed',
            'reopened' => 'Reopened',
            'lead' => 'Lead officer changed',
            'granted' => 'Access given',
            'revoked' => 'Access taken away',
            'evidence' => 'Evidence logged',
            'custody' => 'Custody recorded',
            'report' => 'Field report',
            'report_reviewed' => 'Field report reviewed',
            'finding' => 'Finding recorded',
            'finding_decided' => 'Finding decided',
            'escalated' => 'Escalated',
            'escalation_ack' => 'Escalation acknowledged',
            'escalation_action' => 'Action on the escalation',
            'note' => 'Note',
            'file' => 'Papers added',
            default => ucfirst(str_replace('_', ' ', $this->action)),
        };
    }
}
