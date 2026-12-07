<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One date in court for a matter: set in advance, and what happened recorded after the sitting. */
class LegalHearing extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['sits_on', 'adjourned_to'];

    /** Business commonly set down for a sitting (any other can be typed). */
    public const BUSINESS = [
        'Mention', 'Hearing', 'Continuation of hearing', 'Pre-trial conference', 'Hearing of motion', 'Adoption of written addresses',
        'Report of settlement', 'Ruling', 'Judgment',
    ];

    protected $fillable = ['sits_on', 'business', 'outcome', 'adjourned_to', 'attended_by', 'recorded_by', 'recorded_at', 'created_by'];

    protected function casts(): array
    {
        return ['sits_on' => 'date', 'adjourned_to' => 'date', 'recorded_at' => 'datetime'];
    }

    public function matter(): BelongsTo
    {
        return $this->belongsTo(LegalMatter::class, 'legal_matter_id');
    }

    public function attendee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attended_by');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->whereNull('recorded_at')->where('sits_on', '>=', today()->toDateString());
    }

    /** The sitting has passed and what happened is not yet recorded. */
    public function scopeUnrecorded(Builder $query): Builder
    {
        return $query->whereNull('recorded_at')->where('sits_on', '<', today()->toDateString());
    }

    public function isRecorded(): bool
    {
        return $this->recorded_at !== null;
    }

    public function isPastUnrecorded(): bool
    {
        return $this->recorded_at === null && $this->sits_on->lt(today());
    }
}
