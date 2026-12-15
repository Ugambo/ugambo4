<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email the e-Office sent (or tried to send) with a dispatched letter. */
class DispatchEmail extends Model
{
    public const QUEUED = 'queued';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $fillable = ['kind', 'to_email', 'cc', 'files'];

    protected $attributes = ['status' => self::QUEUED, 'kind' => 'first'];

    protected function casts(): array
    {
        return ['cc' => 'array', 'files' => 'array', 'sent_at' => 'datetime'];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::SENT => 'Sent',
            self::FAILED => 'Not sent',
            default => 'Queued',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this->status) {
            self::SENT => 'bg-brand-100 text-brand-800',
            self::FAILED => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-700',
        };
    }
}
