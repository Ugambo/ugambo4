<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member of staff asks to see the EC or an ED; the office books it into the diary or declines. */
class AppointmentRequest extends Model
{
    use Concerns\StoresPlainDates;

    protected array $plainDates = ['preferred_on'];

    public const PENDING = 'pending';

    public const BOOKED = 'booked';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    public const TIMES = ['any' => 'Any time', 'morning' => 'Morning', 'afternoon' => 'Afternoon'];

    protected $fillable = ['office_id', 'requested_by', 'subject', 'purpose', 'preferred_on', 'preferred_time', 'minutes', 'status',
        'response', 'responded_by', 'responded_at', 'diary_entry_id'];

    protected function casts(): array
    {
        return ['preferred_on' => 'date', 'responded_at' => 'datetime', 'minutes' => 'integer'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(User::class, 'office_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(DiaryEntry::class, 'diary_entry_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function preferenceLabel(): string
    {
        $when = $this->preferred_on ? $this->preferred_on->format('D j M Y') : 'Any day';

        return $when.' · '.(self::TIMES[$this->preferred_time] ?? 'Any time').' · '.$this->minutes.' min';
    }

    public function stateLabel(): string
    {
        return match ($this->status) {
            self::BOOKED => 'Booked'.($this->entry ? ': '.$this->entry->when() : ''),
            self::DECLINED => 'Declined',
            self::WITHDRAWN => 'Withdrawn',
            default => 'Waiting for the office',
        };
    }

    public function stateClasses(): string
    {
        return match ($this->status) {
            self::BOOKED => 'bg-green-100 text-green-800',
            self::DECLINED => 'bg-red-100 text-red-800',
            self::WITHDRAWN => 'bg-gray-100 text-gray-700',
            default => 'bg-amber-100 text-amber-800',
        };
    }
}
