<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A record or document asked of the taxpayer (payroll, ledgers, bank statements…), and when it came. */
class AuditCaseDocument extends Model
{
    protected $fillable = ['description', 'requested_on', 'due_on', 'received_on', 'note'];

    protected function casts(): array
    {
        return ['requested_on' => 'date', 'due_on' => 'date', 'received_on' => 'date'];
    }

    public function isOverdue(): bool
    {
        return ! $this->received_on && $this->due_on && $this->due_on->lt(today());
    }
}
