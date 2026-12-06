<?php

namespace App\Models;

use App\Enums\FileMovementAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The file's movement card: who had it, when, and on whose say-so. */
class FileMovement extends Model
{
    protected $fillable = ['action', 'from_user_id', 'to_user_id', 'file_request_id', 'note', 'by_user_id'];

    protected function casts(): array
    {
        return ['action' => FileMovementAction::class];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(OfficeFile::class, 'file_id');
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user_id');
    }
}
