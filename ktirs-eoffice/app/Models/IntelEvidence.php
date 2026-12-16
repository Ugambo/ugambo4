<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An item of evidence on a case, with every hand it passed through. */
class IntelEvidence extends Model
{
    use StoresPlainDates;

    protected $table = 'intel_evidence';

    protected array $plainDates = ['collected_on'];

    protected $guarded = ['id'];

    public const KINDS = [
        'document' => 'Document', 'photograph' => 'Photograph', 'audio' => 'Audio recording', 'video' => 'Video',
        'digital' => 'Digital (files, device, e-mail)', 'physical' => 'Physical item', 'statement' => 'Statement or interview',
        'financial' => 'Financial record', 'other' => 'Other',
    ];

    public const STATUSES = [
        'held' => 'Held', 'examined' => 'Examined', 'returned' => 'Returned to owner', 'released' => 'Released to another body', 'destroyed' => 'Destroyed',
    ];

    protected function casts(): array
    {
        return ['collected_on' => 'date'];
    }

    public function intelCase(): BelongsTo
    {
        return $this->belongsTo(IntelCase::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by');
    }

    public function custody(): HasMany
    {
        return $this->hasMany(IntelCustody::class)->orderBy('happened_at')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function holderName(): string
    {
        return $this->holder?->name ?? $this->held_by_name ?? '–';
    }

    /** Still in the Service's hands. */
    public function isHeld(): bool
    {
        return in_array($this->status, ['held', 'examined'], true);
    }
}
