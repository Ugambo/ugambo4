<?php

namespace App\Models;

use App\Enums\GateEntryKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One coming-in at the gate (a visitor, a vehicle, a delivery, a contractor, staff out of hours) and its going-out. */
class GateEntry extends Model
{
    protected $fillable = ['kind', 'gate', 'name', 'organisation', 'phone', 'plate_number', 'host_id', 'purpose', 'items', 'tag_no', 'gate_pass_id', 'in_at', 'note'];

    protected function casts(): array
    {
        return ['kind' => GateEntryKind::class, 'in_at' => 'datetime', 'out_at' => 'datetime'];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function gatePass(): BelongsTo
    {
        return $this->belongsTo(GatePass::class, 'gate_pass_id');
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function outLogger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_out_by');
    }

    public function scopeOnPremises(Builder $query): Builder
    {
        return $query->whereNull('out_at');
    }
}
