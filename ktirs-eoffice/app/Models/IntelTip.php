<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Information a member of staff gives the unit: tax evasion, fraud, wrongdoing. */
class IntelTip extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['received' => 'Received', 'case_opened' => 'A case was opened', 'filed' => 'Looked into: no case'];

    protected function casts(): array
    {
        return ['hide_name' => 'boolean', 'handled_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function intelCase(): BelongsTo
    {
        return $this->belongsTo(IntelCase::class, 'case_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
