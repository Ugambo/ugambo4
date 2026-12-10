<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A supplier's quotation for a purchase request: a unit price for each line, and when it can deliver. */
class Quotation extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['quoted_on'];

    protected $fillable = ['purchase_request_id', 'supplier_id', 'reference', 'quoted_on', 'prices', 'total', 'delivery_days', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return ['quoted_on' => 'date', 'prices' => 'array', 'total' => 'decimal:2'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function priceFor(int $lineId): ?float
    {
        $p = $this->prices[$lineId] ?? $this->prices[(string) $lineId] ?? null;

        return $p === null ? null : (float) $p;
    }
}
