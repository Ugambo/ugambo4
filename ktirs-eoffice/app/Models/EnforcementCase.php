<?php

namespace App\Models;

use App\Enums\EnforcementFinding;
use App\Enums\EnforcementStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A compliance visit and what followed it: KTIRS/TACD/ENF/{YEAR}/{SEQ}. */
class EnforcementCase extends Model
{
    protected $fillable = ['business_name', 'tin', 'address', 'phone', 'revenue_centre_id', 'finding', 'amount_demanded', 'visited_on', 'follow_up_on', 'officer_id', 'note'];

    protected function casts(): array
    {
        return [
            'finding' => EnforcementFinding::class, 'status' => EnforcementStatus::class,
            'amount_demanded' => 'decimal:2', 'amount_paid' => 'decimal:2',
            'visited_on' => 'date', 'follow_up_on' => 'date', 'closed_on' => 'date',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'officer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(EnforcementStep::class)->orderBy('done_on')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function outstanding(): float
    {
        return round(max(0, (float) $this->amount_demanded - (float) $this->amount_paid), 2);
    }

    public function isFollowUpDue(): bool
    {
        return $this->status === EnforcementStatus::Open && $this->follow_up_on && $this->follow_up_on->lte(today());
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [EnforcementStatus::Open->value, EnforcementStatus::Legal->value]);
    }
}
