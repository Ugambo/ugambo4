<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a matter's history. */
class LegalMatterEvent extends Model
{
    protected $fillable = ['legal_matter_id', 'action', 'happened_on', 'note', 'amount', 'user_id'];

    public const ACTIONS = [
        'opened' => 'Matter opened',
        'edited' => 'Details changed',
        'counsel' => 'Counsel assigned',
        'filed' => 'Filed in court',
        'hearing' => 'Court sitting',
        'moved' => 'Date moved',
        'judgment' => 'Judgment',
        'appeal' => 'Appeal filed',
        'recovery' => 'Amount recovered',
        'note' => 'Note or court process',
        'closed' => 'Matter closed',
        'reopened' => 'Matter reopened',
    ];

    protected function casts(): array
    {
        return ['happened_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function matter(): BelongsTo
    {
        return $this->belongsTo(LegalMatter::class, 'legal_matter_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst($this->action);
    }
}
