<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A standard letter or memo: subject and text with fields such as {date} or
 * {author} filled in when someone starts a document from it, and blanks in
 * double square brackets ([[name of company]]) the writer must complete
 * before sending. A template of one office (directorate) is offered only to
 * its staff; one with no office, to everyone.
 */
class LetterTemplate extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'document_type', 'directorate_id', 'subject', 'body', 'meta', 'description', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['document_type' => DocumentType::class, 'meta' => 'array', 'is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('templates')
            ->logOnly(['name', 'document_type', 'directorate_id', 'subject', 'is_active'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Active templates offered to $user: everyone's, and their own office's. */
    public function scopeOfferedTo(Builder $query, User $user): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('directorate_id')->when($user->directorate_id, fn ($w) => $w->orWhere('directorate_id', $user->directorate_id)));
    }

    public function officeLabel(): string
    {
        return $this->directorate?->name ?? 'Every office';
    }
}
