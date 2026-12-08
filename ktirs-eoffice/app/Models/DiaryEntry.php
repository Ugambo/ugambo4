<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One engagement in the diary of the EC's or an ED's office. */
class DiaryEntry extends Model
{
    use LogsActivity;

    public const KINDS = [
        'appointment' => 'Appointment',
        'meeting' => 'Meeting',
        'event' => 'Event / function',
        'away' => 'Away (travel, leave)',
    ];

    public const SCHEDULED = 'scheduled';

    public const HELD = 'held';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['office_id', 'kind', 'title', 'starts_at', 'ends_at', 'location', 'with_whom', 'contact', 'notes', 'status',
        'cancel_reason', 'document_id', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('diary')->logOnly(['kind', 'title', 'starts_at', 'ends_at', 'location', 'with_whom', 'status'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(User::class, 'office_id');
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'diary_entry_user')->orderBy('name');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function request(): HasOne
    {
        return $this->hasOne(AppointmentRequest::class);
    }

    public function visitors(): HasMany
    {
        return $this->hasMany(Visitor::class)->orderBy('arrived_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', self::CANCELLED);
    }

    /** Entries that overlap the period [from, to). */
    public function scopeOverlapping(Builder $query, $from, $to): Builder
    {
        return $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    public function scopeOnDay(Builder $query, $day): Builder
    {
        $d = Carbon::parse($day)->startOfDay();

        return $query->overlapping($d, $d->copy()->addDay());
    }

    public function isAway(): bool
    {
        return $this->kind === 'away';
    }

    public function isCancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }

    public function isOpen(): bool
    {
        return $this->status === self::SCHEDULED;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function kindClasses(): string
    {
        return match ($this->kind) {
            'appointment' => 'bg-blue-100 text-blue-800',
            'meeting' => 'bg-green-100 text-green-800',
            'event' => 'bg-purple-100 text-purple-800',
            default => 'bg-amber-100 text-amber-800',
        };
    }

    public function spansDays(): bool
    {
        return ! $this->starts_at->isSameDay($this->ends_at->copy()->subSecond());
    }

    /** "10:00–10:30"; for time away, the days ("Mon 14 Dec – Wed 16 Dec 2026"). */
    public function timeRange(): string
    {
        if ($this->isAway()) {
            $last = $this->ends_at->copy()->subSecond();

            return $this->starts_at->isSameDay($last) ? $this->starts_at->format('D j M Y').' (all day)'
                : $this->starts_at->format('D j M').' – '.$last->format('D j M Y');
        }
        if ($this->spansDays()) {
            return $this->starts_at->format('D j M, H:i').' – '.$this->ends_at->format('D j M, H:i');
        }

        return $this->starts_at->format('H:i').'–'.$this->ends_at->format('H:i');
    }

    public function when(): string
    {
        return $this->isAway() || $this->spansDays() ? $this->timeRange() : $this->starts_at->format('D j M Y').', '.$this->timeRange();
    }

    /** Other engagements of the same office at the same time. */
    public function clashes(): Collection
    {
        return self::clashing($this->office_id, $this->starts_at, $this->ends_at, $this->id);
    }

    public static function clashing(int $officeId, $from, $to, ?int $except = null): Collection
    {
        return self::where('office_id', $officeId)->active()->overlapping($from, $to)
            ->when($except, fn ($q) => $q->whereKeyNot($except))->orderBy('starts_at')->get();
    }

    public function stateLabel(): string
    {
        return match ($this->status) {
            self::HELD => 'Held',
            self::CANCELLED => 'Cancelled',
            default => $this->ends_at->isPast() ? 'Not yet marked held' : 'Scheduled',
        };
    }
}
