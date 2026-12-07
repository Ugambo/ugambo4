<?php

namespace App\Models;

use App\Enums\RefundStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A taxpayer's claim for a refund of tax overpaid: reviewed, approved, and paid by Finance. */
class Refund extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['received_on', 'paid_on'];

    protected $fillable = [
        'number', 'taxpayer_id', 'tax_head_id', 'revenue_centre_id', 'received_on', 'amount_claimed', 'grounds', 'status', 'amount_approved',
        'review_note', 'recommended_by', 'recommended_at', 'decided_by', 'decided_at', 'decision_note', 'paid_on', 'payment_reference',
        'paid_recorded_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date', 'paid_on' => 'date', 'amount_claimed' => 'decimal:2', 'amount_approved' => 'decimal:2', 'status' => RefundStatus::class,
            'recommended_at' => 'datetime', 'decided_at' => 'datetime',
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

    public function recommender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', [RefundStatus::Received->value, RefundStatus::Recommended->value, RefundStatus::Approved->value]);
    }

    /** Whether the amount to approve needs the Executive Chairman. */
    public function needsEc(?float $amount = null): bool
    {
        return ($amount ?? (float) ($this->amount_approved ?? $this->amount_claimed)) > (float) Setting::get('refund_ec_threshold', 1000000);
    }
}
