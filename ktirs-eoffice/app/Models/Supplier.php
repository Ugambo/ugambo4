<?php

namespace App\Models;

use App\Enums\ProcurementKind;
use App\Enums\SupplierStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A supplier, service provider or contractor the Service buys from, with its registration, tax and bank details. */
class Supplier extends Model
{
    protected $fillable = [
        'name', 'registration_number', 'tin', 'address', 'phone', 'email', 'contact_person', 'bank_name', 'bank_account',
        'categories', 'status', 'status_note', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['categories' => 'array', 'status' => SupplierStatus::class];
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SupplierStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === SupplierStatus::Active;
    }

    /** Goods, services and works it supplies, in words. */
    public function categoryLabels(): string
    {
        return collect($this->categories ?? [])->map(fn ($c) => ProcurementKind::tryFrom($c)?->label())->filter()->implode(', ');
    }
}
