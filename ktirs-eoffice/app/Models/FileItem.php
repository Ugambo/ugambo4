<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One folio of a file: a document filed from the e-Office (document_id set)
 * or a paper uploaded into the file (its pages are attachments, category "paper").
 * Folio numbers are never reused; a removed folio stays in the record.
 */
class FileItem extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['title', 'reference', 'item_date', 'tags', 'notes'];

    protected function casts(): array
    {
        return ['item_date' => 'date', 'tags' => 'array'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('files')->logOnly(['file_id', 'folio', 'title', 'reference', 'document_id', 'removal_reason'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(OfficeFile::class, 'file_id');
    }

    public function circular(): BelongsTo
    {
        return $this->belongsTo(Circular::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isDocument(): bool
    {
        return $this->document_id !== null;
    }
}
