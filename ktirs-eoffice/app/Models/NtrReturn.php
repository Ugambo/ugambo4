<?php

namespace App\Models;

use App\Enums\NtrReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An MDA's return of non-tax revenue for a month (or a quarter): what it collected and what it paid in. */
class NtrReturn extends Model
{
    protected $fillable = ['year', 'month', 'received_on', 'collected', 'remitted', 'receipt_details'];

    protected function casts(): array
    {
        return ['status' => NtrReturnStatus::class, 'received_on' => 'date', 'collected' => 'decimal:2', 'remitted' => 'decimal:2', 'checked_at' => 'datetime'];
    }

    public function mda(): BelongsTo
    {
        return $this->belongsTo(NtrMda::class, 'ntr_mda_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function periodLabel(): string
    {
        return $this->mda->periodLabel($this->year, $this->month);
    }

    /** Collected but not paid in to the State's account. */
    public function shortfall(): float
    {
        return round((float) $this->collected - (float) $this->remitted, 2);
    }

    public function wasLate(): bool
    {
        return $this->received_on->gt(NtrMda::dueDate($this->year, $this->month));
    }
}
