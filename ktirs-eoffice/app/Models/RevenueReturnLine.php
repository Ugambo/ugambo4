<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenueReturnLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['revenue_return_id', 'tax_head_id', 'collected', 'banked', 'receipts', 'note'];

    protected function casts(): array
    {
        return ['collected' => 'decimal:2', 'banked' => 'decimal:2', 'receipts' => 'integer'];
    }

    public function revenueReturn(): BelongsTo
    {
        return $this->belongsTo(RevenueReturn::class);
    }

    public function taxHead(): BelongsTo
    {
        return $this->belongsTo(TaxHead::class);
    }
}
