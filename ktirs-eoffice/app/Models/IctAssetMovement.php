<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in an asset's history: registered, issued, returned, moved, sent for repair, back, faulty, disposed. */
class IctAssetMovement extends Model
{
    protected $fillable = ['ict_asset_id', 'action', 'from_user_id', 'to_user_id', 'directorate_id', 'department_id', 'location', 'note', 'user_id'];

    public const ACTIONS = [
        'registered' => 'Registered',
        'assigned' => 'Issued',
        'returned' => 'Returned to the store',
        'moved' => 'Moved',
        'repair' => 'Sent for repair',
        'repaired' => 'Back from repair',
        'faulty' => 'Reported faulty',
        'disposal_proposed' => 'Proposed for disposal',
        'disposal_approved' => 'Disposal approved',
        'disposal_refused' => 'Disposal not approved',
        'disposed' => 'Disposed of',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(IctAsset::class, 'ict_asset_id');
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst($this->action);
    }

    public function place(): ?string
    {
        return collect([$this->department?->name ?? $this->directorate?->name, $this->location])->filter()->implode(', ') ?: null;
    }
}
