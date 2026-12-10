<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item on an order, at the price awarded, with how much of it has come in. */
class PurchaseOrderLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['line_no', 'description', 'unit', 'quantity', 'unit_price', 'amount', 'received_quantity', 'stock_item_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2', 'received_quantity' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function outstanding(): float
    {
        return max(0.0, (float) $this->quantity - (float) $this->received_quantity);
    }
}
