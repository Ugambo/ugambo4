<?php

namespace App\Models;

use App\Enums\PrChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One planned item on the publication calendar: a programme, an advert, a post, an event. */
class PrCalendarItem extends Model
{
    protected $fillable = ['happens_on', 'time', 'channel', 'title', 'outlet', 'details', 'campaign_id', 'press_release_id', 'assigned_to'];

    protected function casts(): array
    {
        return ['happens_on' => 'date', 'channel' => PrChannel::class];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PrCampaign::class, 'campaign_id');
    }

    public function pressRelease(): BelongsTo
    {
        return $this->belongsTo(PressRelease::class, 'press_release_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public const STATUSES = ['planned' => 'Planned', 'done' => 'Done', 'cancelled' => 'Cancelled'];

    public function statusLabel(): string
    {
        return $this->isLate() ? 'Not recorded' : (self::STATUSES[$this->status] ?? $this->status);
    }

    /** Planned, its day gone, and not marked done or cancelled. */
    public function isLate(): bool
    {
        return $this->status === 'planned' && $this->happens_on->lt(today());
    }

    public function badgeClasses(): string
    {
        return match (true) {
            $this->status === 'done' => 'bg-brand-100 text-brand-800',
            $this->status === 'cancelled' => 'bg-gray-200 text-gray-600',
            $this->isLate() => 'bg-red-100 text-red-800',
            default => 'bg-sky-100 text-sky-800',
        };
    }
}
