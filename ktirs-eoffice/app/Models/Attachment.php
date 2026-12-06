<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Number;

/** A privately stored file (random name, SHA-256 recorded). Served only via AttachmentController. */
class Attachment extends Model
{
    use SoftDeletes;

    protected $fillable = ['disk', 'path', 'original_name', 'mime', 'size', 'sha256', 'uploaded_by', 'category'];

    protected $hidden = ['path', 'disk'];

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Personnel-file categories for documents kept on a staff record. */
    public const STAFF_CATEGORIES = [
        'appointment' => 'Appointment letter',
        'confirmation' => 'Confirmation of appointment',
        'promotion' => 'Promotion letter',
        'certificate' => 'Certificate / credential',
        'birth' => 'Birth certificate / age declaration',
        'posting' => 'Posting / redeployment letter',
        'query' => 'Query / disciplinary',
        'medical' => 'Medical',
        'other' => 'Other',
    ];

    public function categoryLabel(): string
    {
        return self::STAFF_CATEGORIES[$this->category] ?? 'Document';
    }

    /** The document this file belongs to, whether attached to it or to one of its minutes. */
    public function document(): ?Document
    {
        $owner = $this->attachable;

        return match (true) {
            $owner instanceof Document => $owner,
            $owner instanceof DocumentMovement => $owner->document,
            default => null,
        };
    }

    public function humanSize(): string
    {
        return Number::fileSize($this->size, precision: 1);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
