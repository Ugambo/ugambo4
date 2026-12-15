<?php

namespace App\Models;

use App\Enums\PrCampaignStatus;
use App\Enums\PrChannel;
use App\Models\Concerns\HasUnitTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A publicity campaign: its plan, approval, activities on the calendar and the report at the end. */
class PrCampaign extends Model
{
    use HasUnitTrail;

    protected $fillable = ['title', 'objective', 'audience', 'channels', 'starts_on', 'ends_on', 'budget'];

    protected function casts(): array
    {
        return ['status' => PrCampaignStatus::class, 'channels' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'budget' => 'decimal:2', 'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrCalendarItem::class, 'campaign_id')->orderBy('happens_on')->orderBy('time');
    }

    public function releases(): HasMany
    {
        return $this->hasMany(PressRelease::class, 'campaign_id');
    }

    public function coverage(): HasMany
    {
        return $this->hasMany(MediaCoverage::class, 'campaign_id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [PrCampaignStatus::Draft, PrCampaignStatus::Returned], true);
    }

    /** @return string[] */
    public function channelLabels(): array
    {
        return collect($this->channels ?? [])->map(fn ($c) => PrChannel::tryFrom($c)?->label())->filter()->values()->all();
    }
}
