<?php

namespace App\Models;

use App\Enums\CoverageTone;
use App\Enums\PrChannel;
use App\Models\Concerns\HasUnitTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A story about the Service in the press, on air or online, with its tone and any response. */
class MediaCoverage extends Model
{
    use HasUnitTrail;

    protected $table = 'media_coverage';

    protected $fillable = ['published_on', 'outlet', 'medium', 'headline', 'url', 'summary', 'tone', 'press_release_id', 'campaign_id'];

    protected function casts(): array
    {
        return ['published_on' => 'date', 'medium' => PrChannel::class, 'tone' => CoverageTone::class, 'responded_at' => 'datetime'];
    }

    public function pressRelease(): BelongsTo
    {
        return $this->belongsTo(PressRelease::class, 'press_release_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PrCampaign::class, 'campaign_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function needsResponse(): bool
    {
        return $this->response_status === 'needed';
    }
}
