<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Internal Audit's check of an approved payment voucher before Finance pays it: pending, passed or queried. */
class VoucherAuditCheck extends Model
{
    protected $fillable = ['document_id', 'status', 'note', 'audit_query_id', 'checked_by', 'checked_at'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function auditQuery(): BelongsTo
    {
        return $this->belongsTo(AuditQuery::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function isPassed(): bool
    {
        return $this->status === 'passed';
    }

    public function label(): string
    {
        return match ($this->status) {
            'passed' => 'Passed by Internal Audit',
            'queried' => 'Queried by Internal Audit',
            default => 'Waiting for Internal Audit\'s check',
        };
    }
}
