<?php

namespace App\Models;

use App\Enums\FollowUpKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A letter, reminder, visit or call to an MDA, with the next step and when it is due. */
class NtrFollowUp extends Model
{
    protected $fillable = ['kind', 'happened_on', 'subject', 'note', 'periods', 'document_id', 'follow_up_on'];

    protected function casts(): array
    {
        return ['kind' => FollowUpKind::class, 'happened_on' => 'date', 'follow_up_on' => 'date', 'done_at' => 'datetime', 'periods' => 'array'];
    }

    public function mda(): BelongsTo
    {
        return $this->belongsTo(NtrMda::class, 'ntr_mda_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** A next step with a date that is not yet done. */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('done_at')->whereNotNull('follow_up_on');
    }

    public function isDue(): bool
    {
        return $this->done_at === null && $this->follow_up_on !== null && $this->follow_up_on->lte(today());
    }
}
