<?php

namespace App\Models;

use App\Enums\IdCardKind;
use App\Enums\IdCardReason;
use App\Enums\IdCardStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A staff ID card, from the request to its return. What it shows is fixed when it is printed. */
class IdCard extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['issued_on', 'expires_on'];

    protected $fillable = ['staff_record_id', 'user_id', 'kind', 'reason', 'status', 'request_note', 'requested_by', 'replaces_id', 'verification_code'];

    protected function casts(): array
    {
        return [
            'status' => IdCardStatus::class, 'kind' => IdCardKind::class, 'reason' => IdCardReason::class, 'details' => 'array',
            'issued_on' => 'date', 'expires_on' => 'date', 'decided_at' => 'datetime', 'printed_at' => 'datetime',
            'collected_at' => 'datetime', 'ended_at' => 'datetime',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class, 'staff_record_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(HrEvent::class, 'subject')->orderBy('id');
    }

    /** Cards the officer holds (printed or in use), whatever their dates. */
    public function scopeHeld(Builder $query): Builder
    {
        return $query->whereIn('status', [IdCardStatus::Printed->value, IdCardStatus::Issued->value]);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [IdCardStatus::Requested->value, IdCardStatus::Approved->value, IdCardStatus::Printed->value]);
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today());
    }

    /** Is the card valid today: in use, not expired, and its holder still in service? */
    public function isValid(): bool
    {
        return $this->status === IdCardStatus::Issued && ! $this->isExpired() && $this->staff && ! $this->staff->hasLeft() && ! $this->staff->trashed();
    }

    /** One line for the verification page and the register. */
    public function standing(): string
    {
        if ($this->status === IdCardStatus::Issued) {
            return match (true) {
                ! $this->staff || $this->staff->hasLeft() || $this->staff->trashed() => 'Not valid: the holder is no longer in the service',
                $this->staff->status?->value === 'suspended' => 'Valid until '.$this->expires_on?->format('j M Y').' (holder on suspension)',
                $this->isExpired() => 'Expired on '.$this->expires_on->format('j M Y'),
                default => 'Valid until '.$this->expires_on?->format('j M Y'),
            };
        }

        return match ($this->status) {
            IdCardStatus::Lost => 'Not valid: reported lost',
            IdCardStatus::Replaced => 'Not valid: replaced by a newer card',
            IdCardStatus::Returned => 'Not valid: returned to HR',
            IdCardStatus::Withdrawn => 'Not valid: withdrawn',
            IdCardStatus::Printed => 'Not yet handed over',
            default => 'Not issued',
        };
    }

    /** Is it within the notice period before expiry? */
    public function isExpiring(?int $days = null): bool
    {
        $days ??= (int) Setting::get('id_card_notice_days', 30);

        return $this->status === IdCardStatus::Issued && $this->expires_on !== null && ! $this->isExpired() && $this->expires_on->lte(today()->addDays($days));
    }
}
