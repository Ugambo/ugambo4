<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Goods received against an order: what came in, into which store, and the Stores receipt it posted. */
class PurchaseDelivery extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['received_on'];

    protected $fillable = ['purchase_order_id', 'received_on', 'delivery_note', 'store_id', 'stock_voucher_id', 'lines', 'notes', 'received_by'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'lines' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function stockVoucher(): BelongsTo
    {
        return $this->belongsTo(StockVoucher::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
