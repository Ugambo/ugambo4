<?php

namespace App\Models;

use App\Enums\AdjustmentReason;
use App\Enums\StockVoucherKind;
use App\Enums\StockVoucherStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A store voucher. Receipts, issues, returns, transfers and opening balances
 * post at once; adjustments and count differences wait for approval.
 * Attachments: delivery notes, invoices, inspection reports.
 */
class StockVoucher extends Model
{
    protected $fillable = [
        'supplier', 'supplier_reference', 'order_reference', 'inspected_by', 'collected_by', 'reason', 'notes', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => StockVoucherKind::class,
            'status' => StockVoucherStatus::class,
            'reason' => AdjustmentReason::class,
            'occurred_at' => 'datetime',
            'decided_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'total_value' => 'decimal:2',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockVoucherLine::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function toStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'to_store_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(User::class, 'party_user_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isPending(): bool
    {
        return $this->status === StockVoucherStatus::Pending;
    }

    public function isPosted(): bool
    {
        return $this->status === StockVoucherStatus::Posted;
    }

    /** An issue the person it was issued to has not yet confirmed. */
    public function awaitsAcknowledgment(): bool
    {
        return $this->kind === StockVoucherKind::Issue && $this->isPosted() && ! $this->acknowledged_at;
    }
}
