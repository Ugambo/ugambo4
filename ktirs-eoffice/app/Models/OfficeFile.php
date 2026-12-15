<?php

namespace App\Models;

use App\Enums\FileCategory;
use App\Enums\FileClassification;
use App\Support\FileAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A file in the file registry: the digital jacket of a (possibly physical)
 * file. Its folios are documents filed from the e-Office and papers uploaded
 * into it. A file is with its custodian unless issued to someone (holder).
 */
class OfficeFile extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'files';

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    // Records stage of a closed file (archive_status)
    public const ARCHIVED = 'archived';

    public const DESTROYED = 'destroyed';

    protected $fillable = [
        'title', 'description', 'category', 'classification', 'directorate_id', 'department_id',
        'location', 'staff_record_id', 'tags', 'opened_on',
    ];

    protected $attributes = ['status' => self::OPEN, 'classification' => 'open'];

    protected function casts(): array
    {
        return [
            'category' => FileCategory::class,
            'classification' => FileClassification::class,
            'tags' => 'array',
            'opened_on' => 'date',
            'closed_on' => 'date',
            'due_back_on' => 'date',
            'held_since' => 'datetime',
            'retention_due_on' => 'date',
            'archived_on' => 'date',
            'reviewed_on' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('files')
            ->logOnly(['file_number', 'title', 'category', 'classification', 'status', 'directorate_id', 'department_id', 'custodian_id', 'holder_id', 'location', 'retention_due_on', 'archive_status', 'archive_box', 'archive_location'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    public function staffRecord(): BelongsTo
    {
        return $this->belongsTo(StaffRecord::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FileItem::class, 'file_id')->orderBy('folio');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(FileRequest::class, 'file_id')->latest('id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FileMovement::class, 'file_id')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'file_id');
    }

    public function disposal(): BelongsTo
    {
        return $this->belongsTo(Disposal::class);
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function isArchived(): bool
    {
        return $this->archive_status === self::ARCHIVED;
    }

    public function isDestroyed(): bool
    {
        return $this->archive_status === self::DESTROYED;
    }

    /** Closed, its retention period has run, and nothing has been done about it yet. */
    public function isDueForRetention(): bool
    {
        return $this->isClosed() && $this->archive_status === null && $this->retention_due_on && $this->retention_due_on->lte(today());
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }

    public function isOut(): bool
    {
        return $this->holder_id !== null;
    }

    public function isOverdue(): bool
    {
        return $this->isOut() && $this->due_back_on && $this->due_back_on->lt(today());
    }

    /** The person who has the file now. */
    public function withUser(): ?User
    {
        return $this->holder ?? $this->custodian;
    }

    public function tagLine(): string
    {
        return implode(', ', $this->tags ?? []);
    }

    /** "a, b; c" → ['a', 'b', 'c'], trimmed, without duplicates, at most 12. */
    public static function parseTags(?string $text): ?array
    {
        $tags = collect(preg_split('/[,;\n]+/', (string) $text))
            ->map(fn ($t) => mb_substr(trim(preg_replace('/\s+/', ' ', $t)), 0, 40))
            ->filter()->unique(fn ($t) => mb_strtolower($t))->take(12)->values()->all();

        return $tags ?: null;
    }

    /** Files whose existence the user may see in the register. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return FileAccess::visibleScope($query, $user);
    }

    /** Files whose contents the user may read. */
    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        return FileAccess::readableScope($query, $user);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereNotNull('holder_id')->whereDate('due_back_on', '<', today());
    }

    public function scopeFilter(Builder $query, array $f): Builder
    {
        return $query
            ->when($f['q'] ?? null, function (Builder $q, string $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn (Builder $w) => $w->where('file_number', 'like', $like)->orWhere('title', 'like', $like)
                    ->orWhere('description', 'like', $like)->orWhere('tags', 'like', $like));
            })
            ->when($f['category'] ?? null, fn (Builder $q, $v) => $q->where('category', $v))
            ->when($f['classification'] ?? null, fn (Builder $q, $v) => $q->where('classification', $v))
            ->when($f['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($f['directorate'] ?? null, fn (Builder $q, $d) => $d === 'none' ? $q->whereNull('directorate_id') : $q->where('directorate_id', $d))
            ->when(($f['where'] ?? null) === 'out', fn (Builder $q) => $q->whereNotNull('holder_id'))
            ->when(($f['where'] ?? null) === 'in', fn (Builder $q) => $q->whereNull('holder_id'))
            ->when(($f['where'] ?? null) === 'overdue', fn (Builder $q) => $q->overdue());
    }
}
