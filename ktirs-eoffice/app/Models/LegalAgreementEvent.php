<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in an agreement's history: registered, changed, renewed, terminated, a note. */
class LegalAgreementEvent extends Model
{
    protected $fillable = ['legal_agreement_id', 'action', 'note', 'previous_end', 'new_end', 'user_id'];

    public const ACTIONS = [
        'registered' => 'Registered',
        'edited' => 'Details changed',
        'renewed' => 'Renewed or extended',
        'terminated' => 'Terminated',
        'note' => 'Note or paper',
    ];

    protected function casts(): array
    {
        return ['previous_end' => 'date', 'new_end' => 'date'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(LegalAgreement::class, 'legal_agreement_id');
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
