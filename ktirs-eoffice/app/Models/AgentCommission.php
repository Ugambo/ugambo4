<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** An agent's commission for a month: a rate on the fees of the papers they sold. */
class AgentCommission extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['paid_on'];

    protected $fillable = ['road_agent_id', 'month', 'collections', 'rate', 'amount', 'status'];

    protected function casts(): array
    {
        return ['status' => CommissionStatus::class, 'collections' => 'decimal:2', 'rate' => 'decimal:2', 'amount' => 'decimal:2', 'approved_at' => 'datetime', 'paid_on' => 'date'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(RoadAgent::class, 'road_agent_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_recorded_by');
    }

    public function monthLabel(): string
    {
        return Carbon::createFromFormat('Y-m-d', $this->month.'-01')->format('F Y');
    }
}
