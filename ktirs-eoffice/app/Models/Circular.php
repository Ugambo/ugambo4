<?php

namespace App\Models;

use App\Enums\CircularAudience;
use App\Enums\CircularStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A circular or announcement to all staff, some directorates or chosen people.
 * Published with the issuer's PIN: its PDF carries their signature and a
 * verification code. Who it went to is fixed at publishing (circular_reads),
 * which also records who read and acknowledged it.
 */
class Circular extends Model
{
    use LogsActivity;

    protected $fillable = ['title', 'body', 'audience', 'directorate_ids', 'user_ids', 'requires_ack', 'expires_on'];

    protected $attributes = ['status' => 'draft', 'audience' => 'all'];

    protected function casts(): array
    {
        return [
            'status' => CircularStatus::class,
            'audience' => CircularAudience::class,
            'directorate_ids' => 'array',
            'user_ids' => 'array',
            'requires_ack' => 'boolean',
            'published_at' => 'datetime',
            'expires_on' => 'date',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('circulars')
            ->logOnly(['reference', 'title', 'audience', 'requires_ack', 'status', 'expires_on', 'file_id'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(OfficeFile::class, 'file_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(CircularRead::class);
    }

    /** This person's copy, if it went to them. */
    public function readFor(User $user): HasOne
    {
        return $this->hasOne(CircularRead::class)->where('user_id', $user->id);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isDraft(): bool
    {
        return $this->status === CircularStatus::Draft;
    }

    public function isPublished(): bool
    {
        return $this->status === CircularStatus::Published;
    }

    public function isWithdrawn(): bool
    {
        return $this->status === CircularStatus::Withdrawn;
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today());
    }

    /** "All staff", "DIRA, DIRB" or "12 people". */
    public function audienceLabel(): string
    {
        return match ($this->audience) {
            CircularAudience::All => 'All staff',
            CircularAudience::Directorates => Directorate::whereIn('id', $this->directorate_ids ?? [])->orderBy('abbreviation')->pluck('abbreviation')->join(', ') ?: '—',
            CircularAudience::Users => $this->isDraft() ? 'Chosen people' : $this->recipients_count.' chosen '.($this->recipients_count === 1 ? 'person' : 'people'),
        };
    }

    /** Published circulars sent to $user. */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where('status', '!=', CircularStatus::Draft->value)
            ->whereHas('reads', fn ($r) => $r->where('user_id', $user->id));
    }

    /** Still to be read, or to be acknowledged, by $user (withdrawn and expired ones excepted). */
    public function scopeWaitingFor(Builder $query, User $user): Builder
    {
        return $query->where('status', CircularStatus::Published->value)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->where(fn ($q) => $q->whereHas('reads', fn ($r) => $r->where('user_id', $user->id)->whereNull('read_at'))
                ->orWhere(fn ($a) => $a->where('requires_ack', true)
                    ->whereHas('reads', fn ($r) => $r->where('user_id', $user->id)->whereNull('acknowledged_at'))));
    }
}
