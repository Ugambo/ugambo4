<?php

namespace App\Models;

use App\Enums\AssetCondition;
use App\Enums\AssetDisposalMethod;
use App\Enums\FixedAssetCategory;
use App\Enums\FixedAssetStatus;
use App\Models\Concerns\HasMaintenance;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An item in the general fixed-asset register (KTIRS/FA/{CODE}/{SEQ}): furniture, a building, a generator, plant or office equipment. */
class FixedAsset extends Model
{
    use HasMaintenance, StoresPlainDates;

    protected array $plainDates = ['acquired_on', 'disposed_on', 'next_service_on'];

    protected $fillable = [
        'tag', 'name', 'category', 'make_model', 'serial_number', 'location', 'directorate_id', 'department_id', 'custodian_id', 'acquired_on',
        'cost', 'supplier_id', 'purchase_order_id', 'condition', 'status', 'notes', 'disposal_reason', 'disposal_requested_by', 'disposed_on',
        'disposal_method', 'disposal_value', 'disposal_approved_by', 'created_by',
        'service_interval_months', 'next_service_on',
    ];

    protected function casts(): array
    {
        return [
            'category' => FixedAssetCategory::class, 'condition' => AssetCondition::class, 'status' => FixedAssetStatus::class,
            'disposal_method' => AssetDisposalMethod::class, 'acquired_on' => 'date', 'disposed_on' => 'date', 'next_service_on' => 'date', 'service_interval_months' => 'integer', 'cost' => 'decimal:2',
            'disposal_value' => 'decimal:2',
        ];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposal_requested_by');
    }

    public function disposalApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposal_approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(ProcurementEvent::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeHeld(Builder $query): Builder
    {
        return $query->where('status', '!=', FixedAssetStatus::Disposed->value);
    }

    /** Where it is, in words: the office and the place. */
    public function whereabouts(): string
    {
        return collect([$this->department?->name ?? $this->directorate?->name, $this->location])->filter()->implode(', ');
    }
}
