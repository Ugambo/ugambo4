<?php

namespace App\Models;

use App\Enums\PressReleaseStatus;
use App\Models\Concerns\HasUnitTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A press release: drafted by Public Relations, approved, then issued to the media. */
class PressRelease extends Model
{
    use HasUnitTrail;

    protected $fillable = ['title', 'body', 'embargo_until', 'campaign_id'];

    protected function casts(): array
    {
        return ['status' => PressReleaseStatus::class, 'embargo_until' => 'datetime', 'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'issued_at' => 'datetime', 'withdrawn_at' => 'datetime', 'outlets' => 'array'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PrCampaign::class, 'campaign_id');
    }

    public function drafter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'drafted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(PrRequest::class);
    }

    public function coverage(): HasMany
    {
        return $this->hasMany(MediaCoverage::class);
    }

    /** Issued to the media but not to be published before the time given. */
    public function isEmbargoed(): bool
    {
        return $this->embargo_until !== null && $this->embargo_until->isFuture();
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [PressReleaseStatus::Draft, PressReleaseStatus::Returned], true);
    }
}
