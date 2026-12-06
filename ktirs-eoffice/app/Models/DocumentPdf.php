<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A stored, signed PDF version of a document, with its verification code and fingerprint. */
class DocumentPdf extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function signature(): BelongsTo
    {
        return $this->belongsTo(Signature::class);
    }

    public function isLatest(): bool
    {
        return ! static::where('document_id', $this->document_id)->where('version', '>', $this->version)->exists();
    }

    public function filename(): string
    {
        return str_replace('/', '-', $this->document->reference ?? 'document').'-v'.$this->version.'.pdf';
    }
}
