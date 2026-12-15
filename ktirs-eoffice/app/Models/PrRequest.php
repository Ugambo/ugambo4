<?php

namespace App\Models;

use App\Enums\PrRequestKind;
use App\Enums\PrRequestStatus;
use App\Models\Concerns\HasUnitTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A unit asking Public Relations for a press release, publicity, a media appearance, coverage or an advert. */
class PrRequest extends Model
{
    use HasUnitTrail;

    protected $fillable = ['kind', 'subject', 'details', 'needed_by', 'directorate_id'];

    protected function casts(): array
    {
        return ['kind' => PrRequestKind::class, 'status' => PrRequestStatus::class, 'needed_by' => 'date', 'closed_at' => 'datetime'];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class, 'directorate_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function pressRelease(): BelongsTo
    {
        return $this->belongsTo(PressRelease::class, 'press_release_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PrCampaign::class, 'campaign_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [PrRequestStatus::New, PrRequestStatus::Accepted], true);
    }
}
