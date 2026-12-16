<?php

namespace App\Models;

use App\Enums\AuditOutcome;
use App\Enums\AuditStatus;
use App\Enums\AuditType;
use App\Enums\TaxpayerType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/** The case file of one taxpayer's audit: KTIRS/TACD/AUD/{YEAR}/{SEQ}. */
class AuditCase extends Model
{
    protected $fillable = [
        'taxpayer_name', 'tin', 'taxpayer_type', 'address', 'phone', 'revenue_centre_id', 'selection_reason',
        'audit_type', 'tax_head_ids', 'period_from', 'period_to', 'lead_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => AuditStatus::class, 'outcome' => AuditOutcome::class, 'audit_type' => AuditType::class,
            'taxpayer_type' => TaxpayerType::class, 'tax_head_ids' => 'array',
            'period_from' => 'date', 'period_to' => 'date', 'notice_issued_on' => 'date', 'fieldwork_started_on' => 'date',
            'findings_issued_on' => 'date', 'response_due_on' => 'date', 'responded_on' => 'date', 'first_instalment_on' => 'date',
            'referred_on' => 'date', 'closed_on' => 'date', 'instalments' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AuditPlan::class, 'audit_plan_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'audit_case_members')->orderBy('name');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AuditCaseEvent::class)->orderBy('happened_on')->orderBy('id');
    }

    public function documentsRequested(): HasMany
    {
        return $this->hasMany(AuditCaseDocument::class)->orderBy('requested_on')->orderBy('id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(AuditFinding::class)->orderBy('id');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(AuditCollection::class)->orderBy('received_on')->orderBy('id');
    }

    public function papers(): MorphMany
    {
        return $this->morphMany(WorkingPaper::class, 'workable')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** @return Collection<int, TaxHead> */
    public function taxHeads(): Collection
    {
        return TaxHead::whereIn('id', $this->tax_head_ids ?: [0])->ordered()->get();
    }

    /** The additional tax assessed: unpaid tax, penalty and interest over all findings. */
    public function assessed(): float
    {
        return round($this->findings->sum(fn (AuditFinding $f) => $f->additional()), 2);
    }

    public function collected(): float
    {
        return round((float) $this->collections->sum('amount'), 2);
    }

    public function balance(): float
    {
        return round(max(0, $this->assessed() - $this->collected()), 2);
    }

    public function isMember(User $user): bool
    {
        return $this->lead_id === $user->id || $this->members->contains('id', $user->id);
    }

    public function periodLabel(): string
    {
        return $this->period_from->format('M Y').' – '.$this->period_to->format('M Y');
    }

    /** Adds assessed_total and collected_total, for lists and reports. */
    public function scopeWithTotals(Builder $query): Builder
    {
        return $query->addSelect([
            'assessed_total' => AuditFinding::selectRaw('coalesce(sum((case when tax_due > tax_paid then tax_due - tax_paid else 0 end) + penalty + interest), 0)')
                ->whereColumn('audit_case_id', 'audit_cases.id'),
            'collected_total' => AuditCollection::selectRaw('coalesce(sum(amount), 0)')->whereColumn('audit_case_id', 'audit_cases.id'),
        ]);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', AuditStatus::Closed->value);
    }
}
