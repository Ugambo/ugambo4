<?php

namespace App\Models;

use App\Enums\IntelCaseStatus;
use App\Enums\IntelClassification;
use App\Enums\IntelOutcome;
use App\Enums\Urgency;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A restricted case file of the Intelligence & Investigation Unit, open to named people only. */
class IntelCase extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['target_on'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => IntelCaseStatus::class, 'classification' => IntelClassification::class, 'outcome' => IntelOutcome::class,
            'urgency' => Urgency::class, 'target_on' => 'date', 'closed_at' => 'datetime', 'reminded_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function tip(): BelongsTo
    {
        return $this->belongsTo(IntelTip::class, 'tip_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(IntelCaseMember::class);
    }

    public function activeMembers(): HasMany
    {
        return $this->hasMany(IntelCaseMember::class)->whereNull('revoked_at');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(IntelEvidence::class)->orderBy('id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(IntelReport::class)->orderBy('id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(IntelFinding::class)->orderBy('id');
    }

    public function escalations(): HasMany
    {
        return $this->hasMany(IntelEscalation::class)->orderBy('id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(IntelHistory::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isOverdue(): bool
    {
        return $this->target_on && $this->status->isLive() && $this->status !== IntelCaseStatus::Review && $this->target_on->lt(today());
    }

    /** "Name, business (TIN)" for lists. */
    public function subjectLine(): string
    {
        return collect([$this->subject_name, $this->subject_org, $this->subject_tin ? 'TIN '.$this->subject_tin : null])->filter()->join(', ') ?: '–';
    }
}
