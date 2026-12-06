<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A payment Finance made (through the bank or the treasury system) against an
 * approved payment voucher, with what was deducted at source. A payment is never
 * deleted: one recorded in error is reversed, with the reason.
 */
class Payment extends Model
{
    protected $fillable = [
        'number', 'document_id', 'budget_line_id', 'paid_on', 'method', 'source_account', 'transaction_reference',
        'payee_name', 'payee_bank', 'payee_account', 'gross_amount', 'wht', 'vat', 'stamp_duty', 'other_deductions',
        'net_amount', 'note', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'paid_on' => 'date', 'method' => PaymentMethod::class, 'reversed_at' => 'datetime',
            'gross_amount' => 'decimal:2', 'wht' => 'decimal:2', 'vat' => 'decimal:2', 'stamp_duty' => 'decimal:2',
            'other_deductions' => 'decimal:2', 'net_amount' => 'decimal:2',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class, 'budget_line_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Stored as a plain date (no time), so date ranges include their last day on every database. */
    public function setPaidOnAttribute(mixed $value): void
    {
        $this->attributes['paid_on'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }

    public function deductions(): float
    {
        return (float) $this->wht + (float) $this->vat + (float) $this->stamp_duty + (float) $this->other_deductions;
    }

    public function scopeStanding($query)
    {
        return $query->whereNull('reversed_at');
    }
}
