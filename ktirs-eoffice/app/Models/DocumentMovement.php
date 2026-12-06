<?php

namespace App\Models;

use App\Enums\MovementAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** One line of the minute sheet. Never edited or deleted once written. */
class DocumentMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['action', 'from_user_id', 'acted_by_id', 'to_user_id', 'minute', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['action' => MovementAction::class, 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function actedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** "Aisha Bello" or "Binta Salisu on behalf of Abdullahi Musa". */
    public function actorLabel(): string
    {
        if ($this->acted_by_id && $this->acted_by_id !== $this->from_user_id) {
            return ($this->actedBy?->name ?? 'Unknown').' on behalf of '.($this->from?->name ?? 'Unknown');
        }

        return $this->from?->name ?? 'Unknown';
    }
}
