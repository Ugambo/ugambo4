<?php

namespace App\Models;

use App\Enums\AssetCategory;
use App\Enums\AssetStatus;
use App\Enums\DisposalMethod;
use App\Models\Concerns\HasMaintenance;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A piece of ICT equipment on the register: where it is, who holds it, and its history. */
class IctAsset extends Model
{
    use HasMaintenance, StoresPlainDates;

    protected array $plainDates = ['acquired_on', 'warranty_until', 'disposed_on', 'next_service_on'];

    protected $fillable = [
        'tag', 'category', 'make', 'model', 'serial_number', 'description', 'acquired_on', 'cost', 'supplier', 'purchase_ref', 'warranty_until',
        'status', 'assigned_to', 'directorate_id', 'department_id', 'location', 'disposed_on', 'disposal_method', 'disposal_note', 'disposed_by', 'notes', 'created_by',
        'disposal_requested_by', 'disposal_requested_at', 'disposal_proposed_method', 'disposal_reason', 'disposal_approved_by', 'disposal_approved_at', 'disposal_approval_note',
        'service_interval_months', 'next_service_on',
    ];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'date', 'warranty_until' => 'date', 'next_service_on' => 'date', 'service_interval_months' => 'integer', 'disposed_on' => 'date', 'cost' => 'decimal:2',
            'category' => AssetCategory::class, 'status' => AssetStatus::class, 'disposal_method' => DisposalMethod::class,
            'disposal_proposed_method' => DisposalMethod::class, 'disposal_requested_at' => 'datetime', 'disposal_approved_at' => 'datetime',
        ];
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function disposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposed_by');
    }

    public function disposalRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposal_requested_by');
    }

    public function disposalApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposal_approved_by');
    }

    /** Proposed for disposal and waiting for the approver. */
    public function awaitsDisposalApproval(): bool
    {
        return $this->disposal_requested_at !== null && $this->disposal_approved_at === null && $this->disposed_on === null;
    }

    /** Approved for disposal, not yet carried out. */
    public function disposalApproved(): bool
    {
        return $this->disposal_approved_at !== null && $this->disposed_on === null;
    }

    public function movements(): HasMany
    {
        return $this->hasMany(IctAssetMovement::class)->orderBy('id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(IctTicket::class)->latest('id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', '!=', AssetStatus::Disposed->value);
    }

    public function label(): string
    {
        return $this->tag.' — '.trim($this->make.' '.$this->model);
    }

    /** Where it is: unit (or department), and the room. */
    public function whereabouts(): string
    {
        $place = $this->department?->name ?? $this->directorate?->name;

        return collect([$place, $this->location])->filter()->implode(', ') ?: 'ICT store';
    }

    public function underWarranty(): bool
    {
        return $this->warranty_until !== null && $this->warranty_until->gte(today());
    }

    /** Years since it was acquired (null if not known). */
    public function age(): ?float
    {
        return $this->acquired_on ? round($this->acquired_on->diffInDays(today()) / 365.25, 1) : null;
    }
}
