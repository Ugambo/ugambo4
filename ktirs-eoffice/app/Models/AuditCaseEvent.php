<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry on an audit case's record: a visit, a meeting, a letter, a response, a decision. */
class AuditCaseEvent extends Model
{
    public const KINDS = [
        'created' => 'Case opened', 'notice' => 'Audit notice issued', 'visit' => 'Visit to the taxpayer', 'meeting' => 'Meeting',
        'fieldwork' => 'Audit started', 'documents' => 'Documents', 'findings' => 'Findings issued', 'response' => 'Taxpayer\'s response',
        'objection' => 'Objection', 'revised' => 'Findings revised', 'instalments' => 'Instalments agreed', 'payment' => 'Payment seen',
        'legal' => 'Referred to Legal Services', 'closed' => 'Case closed', 'reopened' => 'Case reopened', 'assigned' => 'Team assigned', 'papers' => 'Working papers', 'note' => 'Note',
    ];

    /** Kinds an auditor can add by hand; the rest are written by the case's actions. */
    public const MANUAL = ['visit', 'meeting', 'note'];

    protected $fillable = ['kind', 'happened_on', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['happened_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }
}
