<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A local purchase order (KTIRS/PRC/LPO/{YEAR}/{SEQ}) or contract (…/CON/…) issued to the supplier awarded. */
class PurchaseOrder extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['issued_on', 'due_on'];

    protected $fillable = [
        'number', 'kind', 'purchase_request_id', 'supplier_id', 'quotation_id', 'total', 'issued_on', 'due_on', 'status',
        'completed_at', 'certified_by', 'completion_note', 'voucher_document_id', 'issued_by',
    ];

    protected function casts(): array
    {
        return ['status' => PurchaseOrderStatus::class, 'total' => 'decimal:2', 'issued_on' => 'date', 'due_on' => 'date', 'completed_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('line_no');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(PurchaseDelivery::class)->orderBy('id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(FixedAsset::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'voucher_document_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function certifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'certified_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(ProcurementEvent::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function kindLabel(): string
    {
        return $this->kind === 'contract' ? 'Contract' : 'Local purchase order';
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereIn('status', [PurchaseOrderStatus::Issued->value, PurchaseOrderStatus::PartDelivered->value]);
    }

    public function scopeLate(Builder $query): Builder
    {
        return $query->outstanding()->where('due_on', '<', today()->toDateString());
    }

    public function isLate(): bool
    {
        return $this->status->isOutstanding() && $this->due_on->lt(today());
    }
}
