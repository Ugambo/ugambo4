<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the stock ledger; a bin card is these rows for one item in one store. */
class StockMovement extends Model
{
    protected $fillable = ['store_id', 'stock_item_id', 'stock_voucher_id', 'change', 'balance_after', 'unit_cost', 'value_change', 'moved_at'];

    protected function casts(): array
    {
        return ['change' => 'decimal:2', 'balance_after' => 'decimal:2', 'unit_cost' => 'decimal:2', 'value_change' => 'decimal:2', 'moved_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(StockVoucher::class, 'stock_voucher_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
