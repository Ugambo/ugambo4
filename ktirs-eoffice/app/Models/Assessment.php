<?php

namespace App\Models;

use App\Enums\AssessmentKind;
use App\Enums\AssessmentStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** An assessment raised on a taxpayer: what is due for a tax and year, by when. */
class Assessment extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['period_from', 'period_to', 'issued_on', 'due_on'];

    protected $fillable = [
        'number', 'taxpayer_id', 'tax_head_id', 'kind', 'year', 'period_from', 'period_to', 'income', 'amount', 'revenue_centre_id',
        'status', 'issued_on', 'due_on', 'supersedes_id', 'basis', 'note', 'created_by', 'issued_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AssessmentKind::class, 'status' => AssessmentStatus::class, 'year' => 'integer',
            'period_from' => 'date', 'period_to' => 'date', 'issued_on' => 'date', 'due_on' => 'date',
            'income' => 'decimal:2', 'amount' => 'decimal:2',
        ];
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function taxHead(): BelongsTo
    {
        return $this->belongsTo(TaxHead::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function revision(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(TaxCollection::class);
    }

    public function objections(): HasMany
    {
        return $this->hasMany(Objection::class)->latest('id');
    }

    /** Issued or under objection: what the taxpayer owes. */
    public function scopeStanding($query)
    {
        return $query->whereIn('status', [AssessmentStatus::Issued->value, AssessmentStatus::Objected->value]);
    }

    /** Paid against it: the receipts linked to it (summed in a query when not loaded). */
    public function paid(): float
    {
        return round((float) ($this->paid_total ?? ($this->relationLoaded('collections') ? $this->collections->sum('amount') : $this->collections()->sum('amount'))), 2);
    }

    public function balance(): float
    {
        return $this->status->isStanding() ? max(0, round((float) $this->amount - $this->paid(), 2)) : 0.0;
    }

    public function isOverdue(): bool
    {
        return $this->status->isStanding() && $this->due_on && $this->due_on->lt(today()) && $this->balance() > 0;
    }

    public function periodLabel(): string
    {
        return $this->period_from && $this->period_to ? $this->period_from->format('j M Y').' – '.$this->period_to->format('j M Y') : 'Year '.$this->year;
    }
}
