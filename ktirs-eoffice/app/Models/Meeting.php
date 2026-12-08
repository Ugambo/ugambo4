<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use App\Support\WorkingDays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One sitting of a committee: KTIRS/{CODE}/MTG/{YEAR}/{SEQ}. */
class Meeting extends Model
{
    protected $fillable = ['number', 'committee_id', 'title', 'starts_at', 'venue', 'status', 'chaired_by', 'created_by'];

    protected function casts(): array
    {
        return [
            'status' => MeetingStatus::class, 'starts_at' => 'datetime', 'notice_sent_at' => 'datetime', 'held_at' => 'datetime',
            'minutes_sent_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class);
    }

    public function chairman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chaired_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fileItem(): BelongsTo
    {
        return $this->belongsTo(FileItem::class);
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(MeetingAttendee::class)->orderByRaw("case role when 'member' then 0 else 1 end");
    }

    /** Every agenda item, proposed and declined ones included. */
    public function allItems(): HasMany
    {
        return $this->hasMany(AgendaItem::class)->orderBy('position')->orderBy('id');
    }

    /** The agenda: accepted items, in order. */
    public function items(): HasMany
    {
        return $this->allItems()->where('status', AgendaItem::ACCEPTED);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(MeetingAction::class)->orderBy('id');
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->whereIn('status', [MeetingStatus::Draft->value, MeetingStatus::Called->value])->where('starts_at', '>=', now()->startOfDay());
    }

    /** Minutes still not approved this many working days after the meeting. */
    public function minutesLate(): bool
    {
        return $this->status->minutesPending()
            && WorkingDays::between($this->starts_at->copy()->startOfDay(), today()) > (int) Setting::get('meeting_minutes_days', 5);
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->lte(now());
    }

    /** "Tue 15 Dec 2026, 10:00 · Conference room" */
    public function when(): string
    {
        return $this->starts_at->format('D j M Y, H:i').' · '.$this->venue;
    }

    /** The meeting before this one, for the minutes to confirm and matters arising. */
    public function previous(): ?self
    {
        return self::where('committee_id', $this->committee_id)->where('status', MeetingStatus::Approved->value)
            ->where('starts_at', '<', $this->starts_at)->orderByDesc('starts_at')->first();
    }
}
