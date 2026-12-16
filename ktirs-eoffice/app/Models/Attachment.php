<?php

namespace App\Models;

use App\Jobs\ExtractAttachmentText;
use App\Services\Records\TextExtractor;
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

    protected $hidden = ['path', 'disk', 'text'];

    // Text read from the file so it can be searched (Phase 19)
    public const TEXT_PENDING = 'pending';

    public const TEXT_DONE = 'done';

    public const TEXT_EMPTY = 'empty';         // nothing readable found (e.g. a scan with no OCR engine)

    public const TEXT_FAILED = 'failed';

    public const TEXT_UNSUPPORTED = 'unsupported';

    protected function casts(): array
    {
        return ['text_extracted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // New files are read in the background so their words can be searched
        static::created(function (Attachment $attachment) {
            if ($attachment->isUnread()) {
                $attachment->forceFill(['text_status' => self::TEXT_UNSUPPORTED])->saveQuietly();

                return;
            }
            if (TextExtractor::enabled() && TextExtractor::supports($attachment->mime)) {
                $attachment->forceFill(['text_status' => self::TEXT_PENDING])->saveQuietly();
                ExtractAttachmentText::dispatch($attachment->id)->afterCommit();
            }
        });
    }

    /** Owners whose files are never read for search: intelligence papers stay only in their case. */
    public const UNREAD_OWNERS = [IntelCase::class, IntelEvidence::class, IntelReport::class, IntelTip::class];

    public function isUnread(): bool
    {
        return in_array($this->attachable_type, self::UNREAD_OWNERS, true);
    }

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

    /** A short note on whether the file's words can be searched, for lists. */
    public function textLabel(): ?string
    {
        return match ($this->text_status) {
            self::TEXT_DONE => $this->text_method === 'ocr' ? 'Searchable (read by OCR)' : 'Searchable',
            self::TEXT_PENDING => 'Reading the text…',
            self::TEXT_EMPTY => 'No readable text',
            self::TEXT_FAILED => 'Text could not be read',
            default => null,
        };
    }

    /** A few words of the file's text around $term, for search results. */
    public function snippet(string $term, int $around = 80): ?string
    {
        return self::excerpt((string) $this->text, $term, $around);
    }

    public static function excerpt(string $text, string $term, int $around = 80): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $at = mb_stripos($text, $term);
        if ($text === '' || $at === false) {
            return null;
        }
        $start = max(0, $at - $around);
        $piece = mb_substr($text, $start, mb_strlen($term) + 2 * $around);

        return ($start > 0 ? '…' : '').$piece.($start + mb_strlen($piece) < mb_strlen($text) ? '…' : '');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
