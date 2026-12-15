<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\DispatchStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An entry in the outgoing dispatch register: an e-Office letter sent to
 * Registry for dispatch, or a letter produced elsewhere and recorded here.
 * Attachments: the signed copy (category signed_copy) and proof of dispatch
 * or delivery (category proof).
 */
class Dispatch extends Model
{
    use LogsActivity;

    protected $fillable = [
        'reference', 'subject', 'letter_date', 'addressee_name', 'addressee_organisation', 'addressee_address',
        'addressee_email', 'directorate_id', 'notes',
    ];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => DispatchStatus::class,
            'method' => DeliveryMethod::class,
            'letter_date' => 'date',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'emailed_by_system' => 'boolean',
            'cc_emails' => 'array',
        ];
    }

    public const CATEGORIES = [
        'signed_copy' => 'Signed copy',
        'proof' => 'Proof of dispatch / delivery',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Emails the e-Office sent (or tried to send) with the letter, oldest first. */
    public function emails(): HasMany
    {
        return $this->hasMany(DispatchEmail::class)->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function addresseeLine(): string
    {
        return collect([$this->addressee_name, $this->addressee_organisation])->filter()->join(', ') ?: '—';
    }

    /** What a person sees in the dispatch register: all of it, or (a P.A.) their own office's. */
    public function scopeInRegisterOf(Builder $query, User $user): Builder
    {
        return $query->when($user->seesOnlyOwnOffice(), fn ($q) => $q->where(fn ($w) => $w->where('office_id', $user->pa_to_id)
            ->orWhere('created_by', $user->id)->orWhere('requested_by', $user->id)));
    }

    public function scopeFilter(Builder $query, array $f): Builder
    {
        return $query
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('dispatch_number', 'like', "%{$t}%")
                ->orWhere('reference', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")
                ->orWhere('addressee_name', 'like', "%{$t}%")->orWhere('addressee_organisation', 'like', "%{$t}%")))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['method'] ?? null, fn ($q, $m) => $q->where('method', $m))
            ->when($f['directorate'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('registry')
            ->logOnly(['dispatch_number', 'reference', 'status', 'method', 'dispatched_at', 'received_by_name', 'delivered_at'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
