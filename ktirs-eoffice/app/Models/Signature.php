<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Signature extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_final' => 'boolean',
            'with_stamp' => 'boolean',
            'signed_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(DocumentMovement::class);
    }

    public function label(): string
    {
        return match (true) {
            $this->is_final => 'Final approval',
            $this->kind === 'author' => 'Signed by the author',
            $this->kind === 'hr' => 'Granted and recorded by HR',
            default => 'Approved',
        };
    }
}
