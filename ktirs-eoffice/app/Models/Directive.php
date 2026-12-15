<?php

namespace App\Models;

use App\Enums\DirectiveStatus;
use App\Enums\Urgency;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** An instruction from the EC, an ED, a Director or a head to named officers, each answering for their part. */
class Directive extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['due_on'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'closed_at' => 'datetime', 'status' => DirectiveStatus::class, 'urgency' => Urgency::class];
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DirectiveAssignment::class)->orderBy('id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(DirectiveUpdate::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isOverdue(): bool
    {
        return $this->status === DirectiveStatus::Open && $this->due_on->lt(today());
    }

    /** Share of the officers' parts completed, 0–100. */
    public function completion(): int
    {
        $parts = $this->assignments;

        return $parts->isEmpty() ? 0 : (int) round($parts->avg(fn (DirectiveAssignment $a) => $a->status->isFinished() ? 100 : $a->progress));
    }
}
