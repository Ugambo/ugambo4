<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A field report: what was done, where, what was seen. */
class IntelReport extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['report_on'];

    protected $guarded = ['id'];

    public const STATUSES = ['submitted' => 'Submitted', 'accepted' => 'Accepted', 'returned' => 'Returned'];

    protected function casts(): array
    {
        return ['report_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function intelCase(): BelongsTo
    {
        return $this->belongsTo(IntelCase::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
