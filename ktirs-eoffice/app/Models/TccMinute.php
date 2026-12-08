<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a TCC application's minute trail: who did what with the file, to whom, and their minute. */
class TccMinute extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'received' => 'Received the application',
        'sent' => 'Sent the file',
        'queried' => 'Queried the taxpayer',
        'recommended' => 'Recommended for approval',
        'approved' => 'Approved',
        'returned' => 'Returned the file',
        'refused' => 'Refused',
        'recorded' => 'Recorded the certificate issued',
        'called_for' => 'Called for the file',
        'adjusted' => 'Adjusted the assessment',
        'note' => 'Minuted',
    ];

    protected $fillable = ['tcc_application_id', 'user_id', 'action', 'to_user_id', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
