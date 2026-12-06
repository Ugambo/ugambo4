<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How much of an item a store holds, and its weighted average cost. */
class StockLevel extends Model
{
    protected $fillable = ['store_id', 'stock_item_id', 'quantity', 'average_cost', 'bin_location'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'average_cost' => 'decimal:2'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function value(): float
    {
        return round((float) $this->quantity * (float) $this->average_cost, 2);
    }

    /** At or below the item's reorder level (items with a reorder level only). */
    public function scopeLow(Builder $query): Builder
    {
        return $query->whereHas('item', fn ($i) => $i->where('is_active', true)->where('reorder_level', '>', 0))
            ->whereRaw('quantity <= (select reorder_level from stock_items where stock_items.id = stock_levels.stock_item_id)');
    }
}
