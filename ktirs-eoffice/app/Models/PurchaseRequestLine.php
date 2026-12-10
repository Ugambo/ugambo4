<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item on a purchase request, with the unit's estimate of its cost. */
class PurchaseRequestLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['line_no', 'description', 'unit', 'quantity', 'estimated_unit_cost', 'amount'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'estimated_unit_cost' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }
}
