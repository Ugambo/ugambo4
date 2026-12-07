<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An entry in a service case's trail: a note, what the taxpayer was told, an assignment or a change of status. */
class ServiceCaseNote extends Model
{
    protected $fillable = ['service_case_id', 'user_id', 'kind', 'body'];

    public function serviceCase(): BelongsTo
    {
        return $this->belongsTo(ServiceCase::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            'reply' => 'Told the taxpayer',
            'assigned' => 'Assigned',
            'status' => 'Status',
            default => 'Note',
        };
    }
}
