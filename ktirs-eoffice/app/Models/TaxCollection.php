<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A receipt from the payment platform: tax or revenue paid into a collecting bank. */
class TaxCollection extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['paid_on'];

    protected $fillable = [
        'receipt_number', 'paid_on', 'payer_name', 'tin', 'taxpayer_id', 'tax_head_id', 'revenue_centre_id', 'mda', 'bank',
        'payment_reference', 'amount', 'assessment_id', 'bank_line_id', 'source', 'created_by',
    ];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2'];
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

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function bankLine(): BelongsTo
    {
        return $this->belongsTo(BankLine::class);
    }

    public function scopeUnmatched($query)
    {
        return $query->whereNull('bank_line_id');
    }
}
