<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved state of a document: its subject, body, items and the names of its papers. Drafts saved before the
 * document went out are the author's own; what was sent, revised after a return, or restored is seen by everyone who
 * can see the document.
 */
class DocumentVersion extends Model
{
    public const STAGES = [
        'draft' => 'Draft saved',
        'sent' => 'Sent',
        'revised' => 'Revised after return',
        'restored' => 'Restored',
    ];

    protected $fillable = ['document_id', 'number', 'stage', 'subject', 'body', 'items', 'total_amount', 'attachment_names', 'note', 'fingerprint', 'saved_by'];

    protected function casts(): array
    {
        return ['items' => 'array', 'attachment_names' => 'array', 'total_amount' => 'decimal:2', 'number' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function saver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saved_by');
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage] ?? ucfirst($this->stage);
    }

    /** A draft state: saved, or put back to an earlier version, before it went out. */
    public function isDraft(): bool
    {
        return in_array($this->stage, ['draft', 'restored'], true);
    }

    /** The versions this person may see: all of them for the author and whoever wrote it for them, else not drafts. */
    public function scopeVisibleTo(Builder $query, User $user, Document $document): Builder
    {
        $own = in_array($user->id, array_filter([$document->created_by, $document->composed_by]), true);

        return $own ? $query : $query->whereNotIn('stage', ['draft', 'restored']);
    }
}
