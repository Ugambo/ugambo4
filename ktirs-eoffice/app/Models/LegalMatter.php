<?php

namespace App\Models;

use App\Enums\LegalMatterKind;
use App\Enums\MatterOutcome;
use App\Enums\MatterStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A matter handled by Legal Services: KTIRS/LSD/MAT/{YEAR}/{SEQ}. */
class LegalMatter extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['filed_on', 'next_hearing_on', 'judgment_on', 'closed_on'];

    public const SIDES = ['claimant' => 'KTIRS sues, appeals or prosecutes', 'defendant' => 'KTIRS is sued or answers an appeal'];

    public const RESULTS = ['for' => 'For KTIRS', 'against' => 'Against KTIRS', 'part' => 'Partly for KTIRS'];

    /** Courts and tribunals offered when a matter is opened (any other can be typed). */
    public const COURTS = [
        'Tax Appeal Tribunal (North-West Zone)', 'High Court of Katsina State', 'Federal High Court', 'Magistrate Court', 'Mobile court (tax offences)',
        'National Industrial Court', 'Court of Appeal', 'Supreme Court', 'Arbitration', 'Out of court (demand and negotiation)',
    ];

    protected $fillable = [
        'kind', 'our_side', 'title', 'other_party', 'other_party_counsel', 'tin', 'taxpayer_id', 'court', 'suit_number', 'judge', 'amount_claimed',
        'directorate_id', 'audit_case_id', 'enforcement_case_id', 'counsel_id', 'external_counsel', 'fee_agreed', 'summary',
    ];

    protected function casts(): array
    {
        return [
            'kind' => LegalMatterKind::class, 'status' => MatterStatus::class, 'outcome' => MatterOutcome::class,
            'filed_on' => 'date', 'next_hearing_on' => 'date', 'judgment_on' => 'date', 'closed_on' => 'date',
            'amount_claimed' => 'decimal:2', 'fee_agreed' => 'decimal:2', 'judgment_amount' => 'decimal:2', 'amount_recovered' => 'decimal:2',
        ];
    }

    public function counsel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counsel_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function auditCase(): BelongsTo
    {
        return $this->belongsTo(AuditCase::class);
    }

    public function enforcementCase(): BelongsTo
    {
        return $this->belongsTo(EnforcementCase::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function hearings(): HasMany
    {
        return $this->hasMany(LegalHearing::class)->orderBy('sits_on')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LegalMatterEvent::class)->orderBy('happened_on')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', MatterStatus::Closed->value);
    }

    /** Before a court with no date set: the counsel must find out the next date. */
    public function scopeWithoutDate(Builder $query): Builder
    {
        return $query->whereIn('status', [MatterStatus::InCourt->value, MatterStatus::Appeal->value])->whereNull('next_hearing_on');
    }

    public function fromReferral(): bool
    {
        return $this->audit_case_id !== null || $this->enforcement_case_id !== null;
    }

    /**
     * Recovered so far. For a case referred by Tax Audit the payments are recorded on that case:
     * what was paid on the audit case since it was referred, or on the enforcement case.
     */
    public function recovered(): float
    {
        if ($this->audit_case_id && $this->auditCase) {
            $since = $this->auditCase->referred_on;

            return round((float) $this->auditCase->collections->filter(fn ($c) => ! $since || $c->received_on->gte($since))->sum('amount'), 2);
        }
        if ($this->enforcement_case_id && $this->enforcementCase) {
            return round((float) $this->enforcementCase->amount_paid, 2);
        }

        return round((float) $this->amount_recovered, 2);
    }

    /** What KTIRS is owed: the judgment sum if one was given for it, else the claim. */
    public function due(): ?float
    {
        if ($this->our_side !== 'claimant') {
            return null;
        }
        $base = $this->judgment_amount !== null ? (float) $this->judgment_amount : ($this->amount_claimed !== null ? (float) $this->amount_claimed : null);

        return $base === null ? null : round($base, 2);
    }

    public function outstanding(): ?float
    {
        $due = $this->due();

        return $due === null ? null : round(max(0, $due - $this->recovered()), 2);
    }

    public function sideLabel(): string
    {
        return $this->our_side === 'claimant'
            ? ($this->kind === LegalMatterKind::Prosecution ? 'Prosecution' : 'Claimant')
            : ($this->kind === LegalMatterKind::TatAppeal ? 'Respondent' : 'Defendant');
    }

    public function resultLabel(): ?string
    {
        return $this->judgment_result ? self::RESULTS[$this->judgment_result] ?? $this->judgment_result : null;
    }

    public function nextHearing(): ?LegalHearing
    {
        return $this->hearings->first(fn ($h) => $h->recorded_at === null && $h->sits_on->gte(today()));
    }
}
