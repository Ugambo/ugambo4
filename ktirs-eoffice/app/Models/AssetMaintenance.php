<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One entry in the maintenance log of a fixed asset or a piece of ICT equipment: what was done, by whom, at what cost. */
class AssetMaintenance extends Model
{
    use StoresPlainDates;

    public const KINDS = [
        'service' => 'Routine service',
        'repair' => 'Repair',
        'inspection' => 'Inspection',
        'other' => 'Other work',
    ];

    protected $table = 'asset_maintenance';

    protected array $plainDates = ['done_on', 'next_due_on'];

    protected $fillable = ['kind', 'done_on', 'description', 'cost', 'done_by', 'next_due_on', 'recorded_by'];

    protected function casts(): array
    {
        return ['done_on' => 'date', 'next_due_on' => 'date', 'cost' => 'decimal:2'];
    }

    public function maintainable(): MorphTo
    {
        return $this->morphTo();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }
}
