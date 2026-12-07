<?php

namespace App\Models;

use App\Enums\AgreementKind;
use App\Models\Concerns\StoresPlainDates;
use App\Support\ExpiryState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An agreement of the Service on the register: KTIRS/LSD/AGR/{YEAR}/{SEQ}. */
class LegalAgreement extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['signed_on', 'starts_on', 'ends_on', 'terminated_on'];

    protected $fillable = ['title', 'kind', 'counterparty', 'directorate_id', 'value', 'signed_on', 'starts_on', 'ends_on', 'legal_advice_request_id', 'notes'];

    protected function casts(): array
    {
        return [
            'kind' => AgreementKind::class, 'value' => 'decimal:2',
            'signed_on' => 'date', 'starts_on' => 'date', 'ends_on' => 'date', 'terminated_on' => 'date',
        ];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(LegalAdviceRequest::class, 'legal_advice_request_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LegalAgreementEvent::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /** In force and ending within the notice period, or already past its end date. */
    public function scopeToRenew(Builder $query): Builder
    {
        return $query->active()->whereNotNull('ends_on')
            ->where('ends_on', '<=', today()->addDays(self::noticeDays())->toDateString());
    }

    public static function noticeDays(): int
    {
        return (int) Setting::get('legal_agreement_notice_days', 60);
    }

    public function isTerminated(): bool
    {
        return $this->status === 'terminated';
    }

    /** open (no end date), terminated, or the expiry state of the end date: expired, expiring, current. */
    public function state(): string
    {
        return match (true) {
            $this->isTerminated() => 'terminated',
            $this->ends_on === null => 'open',
            default => ExpiryState::of($this->ends_on, self::noticeDays()),
        };
    }

    public function stateLabel(): string
    {
        return match ($this->state()) {
            'terminated' => 'Terminated '.$this->terminated_on?->format('j M Y'),
            'open' => 'In force (no end date)',
            'expired' => 'Ended '.$this->ends_on->format('j M Y'),
            default => ExpiryState::label($this->ends_on, self::noticeDays()),
        };
    }

    public function stateClasses(): string
    {
        return match ($this->state()) {
            'terminated' => 'bg-gray-100 text-gray-600',
            'open' => 'bg-brand-100 text-brand-800',
            default => ExpiryState::classes($this->ends_on, self::noticeDays()),
        };
    }
}
