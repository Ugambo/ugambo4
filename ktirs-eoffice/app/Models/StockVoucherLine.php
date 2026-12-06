<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockVoucherLine extends Model
{
    protected $fillable = ['stock_item_id', 'document_item_id', 'quantity', 'unit_cost', 'quantity_requested', 'system_quantity', 'counted_quantity', 'note'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2', 'unit_cost' => 'decimal:2', 'quantity_requested' => 'decimal:2',
            'system_quantity' => 'decimal:2', 'counted_quantity' => 'decimal:2',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(StockVoucher::class, 'stock_voucher_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function documentItem(): BelongsTo
    {
        return $this->belongsTo(DocumentItem::class);
    }

    public function value(): float
    {
        return round((float) $this->quantity * (float) $this->unit_cost, 2);
    }
}
