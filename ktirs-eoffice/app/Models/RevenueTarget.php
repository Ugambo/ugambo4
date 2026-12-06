<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenueTarget extends Model
{
    protected $fillable = ['revenue_centre_id', 'tax_head_id', 'year', 'month', 'amount', 'set_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'year' => 'integer', 'month' => 'integer'];
    }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function taxHead(): BelongsTo
    {
        return $this->belongsTo(TaxHead::class);
    }
}
