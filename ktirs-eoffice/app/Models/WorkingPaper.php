<?php

namespace App\Models;

use App\Enums\PaperStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A working paper on an internal audit or a tax audit case (WP-01, WP-02… within the audit): the
 * objective of the test, the work done, the results and the auditor's conclusion, with the schedules
 * and evidence attached. A reviewer other than the preparer reviews it; a reviewed paper is locked.
 */
class WorkingPaper extends Model
{
    protected $fillable = [
        'reference', 'title', 'objective', 'work_done', 'results', 'conclusion', 'status', 'prepared_by', 'submitted_at',
        'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return ['status' => PaperStatus::class, 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function workable(): MorphTo
    {
        return $this->morphTo();
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** The audit's number and the paper's reference, e.g. KTIRS/IAU/ENG/2027/0003 · WP-02. */
    public function fullReference(): string
    {
        return ($this->workable?->number ?? '').' · '.$this->reference;
    }

    /** Internal audit or tax audit, for the screens. */
    public function isInternal(): bool
    {
        return $this->workable_type === (new AuditEngagement)->getMorphClass();
    }

    public function ownerUrl(): string
    {
        return $this->isInternal() ? route('internal-audit.engagements.show', $this->workable_id) : route('tax-audit.cases.show', $this->workable_id);
    }
}
