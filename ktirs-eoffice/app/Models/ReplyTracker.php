<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use App\Support\WorkingDays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A reply being followed up by an office (the EC's or an ED's): one the Service owes to a letter it
 * received (owed), or one it awaits to a letter it sent (awaited). Open until the reply goes out (or
 * comes in), or the office closes it with a reason.
 */
class ReplyTracker extends Model
{
    use StoresPlainDates;

    public const OWED = 'owed';

    public const AWAITED = 'awaited';

    public const OPEN = 'open';

    public const ANSWERED = 'answered';

    public const CLOSED = 'closed';

    /** Why a tracker was closed without a reply on record. */
    public const CLOSE_REASONS = [
        'answered_otherwise' => 'Answered another way (phone, email, a meeting, a letter outside the e-Office)',
        'no_reply_needed' => 'No reply needed after all',
        'overtaken' => 'Overtaken by events',
    ];

    protected array $plainDates = ['due_on'];

    protected $fillable = ['direction', 'document_id', 'office_id', 'officer_id', 'due_on', 'status', 'answered_at', 'answer_document_id',
        'close_reason', 'close_note', 'closed_by', 'closed_at', 'chases', 'last_chased_at', 'created_by'];

    protected $attributes = ['status' => self::OPEN, 'chases' => 0];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'answered_at' => 'datetime', 'closed_at' => 'datetime', 'last_chased_at' => 'datetime', 'chases' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(User::class, 'office_id');
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'officer_id');
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'answer_document_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReplyTrackerEvent::class)->orderBy('id');
    }

    public function scopeOwed(Builder $query): Builder
    {
        return $query->where('direction', self::OWED);
    }

    public function scopeAwaited(Builder $query): Builder
    {
        return $query->where('direction', self::AWAITED);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::OPEN);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->where('due_on', '<', today()->toDateString());
    }

    /** Open and due by the given date (today and the overdue ones included). */
    public function scopeDueBy(Builder $query, string $date): Builder
    {
        return $query->open()->where('due_on', '<=', $date);
    }

    public function isOwed(): bool
    {
        return $this->direction === self::OWED;
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_on->lt(today());
    }

    /** When it stopped being open: the reply's date, or the day it was closed. */
    public function endedAt(): ?Carbon
    {
        return $this->answered_at ?? $this->closed_at;
    }

    public function answeredOnTime(): bool
    {
        return $this->status === self::ANSWERED && $this->answered_at && $this->answered_at->copy()->startOfDay()->lte($this->due_on);
    }

    /** Working days from receipt (or sending) of the letter to the reply. */
    public function workingDaysToAnswer(): ?int
    {
        $start = $this->startedOn();

        return $this->status === self::ANSWERED && $this->answered_at && $start ? WorkingDays::between($start, $this->answered_at) : null;
    }

    /** The day the clock started: the letter received (owed), or sent (awaited). */
    public function startedOn(): ?Carbon
    {
        $doc = $this->document;
        if (! $doc) {
            return $this->created_at;
        }

        return $this->isOwed()
            ? ($doc->received_at ?? $this->created_at)
            : ($doc->latestDispatch?->dispatched_at ?? $this->created_at);
    }

    public function directionLabel(): string
    {
        return $this->isOwed() ? 'Reply we owe' : 'Reply we await';
    }

    /** The other side: who wrote to us, or who we wrote to. */
    public function party(): string
    {
        return (string) ($this->document?->external_party ?: '—');
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->status === self::ANSWERED => ($this->isOwed() ? 'Replied ' : 'Reply received ').$this->answered_at?->format('j M Y'),
            $this->status === self::CLOSED => 'Closed: '.lcfirst(explode(' (', self::CLOSE_REASONS[$this->close_reason] ?? 'closed')[0]),
            $this->isOverdue() => 'Overdue since '.$this->due_on->format('j M'),
            default => 'Due '.$this->due_on->format('j M Y'),
        };
    }

    public function stateClasses(): string
    {
        return match (true) {
            $this->status === self::ANSWERED => 'bg-brand-100 text-brand-800',
            $this->status === self::CLOSED => 'bg-gray-100 text-gray-700',
            $this->isOverdue() => 'bg-red-100 text-red-800',
            $this->due_on->lte(WorkingDays::add(today(), 2)) => 'bg-gold-100 text-gold-900',
            default => 'bg-blue-100 text-blue-800',
        };
    }
}
