<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Enums\PaymentStatus;
use App\Enums\StockVoucherKind;
use App\Enums\StoreRequisitionStatus;
use App\Enums\Urgency;
use App\Support\Roles;
use App\Support\WorkingDays;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * A routed directorate activity (memo, internal letter, report, payment voucher,
 * store requisition, leave/HR request, incoming or outgoing letter). Content is frozen once sent; everything after that is
 * recorded as movements on the minute trail.
 */
class Document extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'type', 'subject', 'body', 'urgency', 'is_confidential', 'directorate_id', 'department_id',
        'created_by', 'composed_by', 'addressed_to_id', 'through_ids', 'related_document_id', 'meta', 'total_amount',
        'external_party', 'external_reference', 'external_date', 'received_at', 'received_via',
    ];

    protected $attributes = [
        'status' => 'draft',
        'urgency' => 'normal',
        'is_confidential' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'status' => DocumentStatus::class,
            'urgency' => Urgency::class,
            'is_confidential' => 'boolean',
            'through_ids' => 'array',
            'meta' => 'array',
            'total_amount' => 'decimal:2',
            'held_since' => 'datetime',
            'sent_at' => 'datetime',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
            'locked_at' => 'datetime',
            'external_date' => 'date',
            'received_at' => 'datetime',
            'received_via' => DeliveryMethod::class,
            'store_status' => StoreRequisitionStatus::class,
            'pay_status' => PaymentStatus::class,
        ];
    }

    // ---------------------------------------------------------------- relations

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function composer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'composed_by');
    }

    public function addressedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'addressed_to_id');
    }

    /** The file in the file registry this document has been put into. */
    public function file(): BelongsTo
    {
        return $this->belongsTo(OfficeFile::class, 'file_id');
    }

    /** The store a store requisition is addressed to. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** Store vouchers issued against this requisition. */
    public function storeIssues(): HasMany
    {
        return $this->hasMany(StockVoucher::class)->where('kind', StockVoucherKind::Issue->value);
    }

    /** The budget line a payment voucher is charged to. */
    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    /** Payments recorded by Finance against this voucher (reversed ones included). */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_holder_id');
    }

    public function finalApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'final_approved_by');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'related_document_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DocumentItem::class)->orderBy('line_no');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(DocumentMovement::class)->orderBy('id');
    }

    public function latestTransfer(): HasOne
    {
        return $this->hasOne(DocumentMovement::class)->ofMany(['id' => 'max'], function ($q) {
            $q->whereIn('action', array_map(fn ($a) => $a->value, array_filter(MovementAction::cases(), fn ($a) => $a->transfersHolder())));
        });
    }

    public function ccUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'document_recipients')->withPivot(['read_at', 'added_by'])->withTimestamps();
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(DocumentRecipient::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class)->orderBy('signed_at')->orderBy('id');
    }

    public function pdfs(): HasMany
    {
        return $this->hasMany(DocumentPdf::class)->orderBy('version');
    }

    public function latestPdf(): HasOne
    {
        return $this->hasOne(DocumentPdf::class)->latestOfMany('version');
    }

    /** Dispatch record(s) for an outgoing letter; the latest is the one that counts. */
    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class)->orderBy('id');
    }

    public function latestDispatch(): HasOne
    {
        return $this->hasOne(Dispatch::class)->latestOfMany();
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderBy('number');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    // ---------------------------------------------------------------- scopes

    /** Inbox order: most urgent first, then the longest waiting. */
    public function scopeInboxOrder(Builder $query): Builder
    {
        return $query->orderByRaw("CASE urgency WHEN 'very_urgent' THEN 3 WHEN 'urgent' THEN 2 ELSE 1 END DESC")
            ->orderBy('held_since');
    }

    /**
     * Sent documents $user may read (same rules as DocumentPolicy::view), for
     * search and registers. Drafts are never included.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $query->where('status', '!=', DocumentStatus::Draft->value);

        if ($user->isEc() || ($user->can(Roles::AUDIT_DOCUMENTS) && $user->can(Roles::AUDIT_CONFIDENTIAL))) {
            return $query;
        }

        $inTrail = function (Builder $q, array $ids) {
            $q->whereIn('created_by', $ids)
                ->orWhereIn('composed_by', $ids)
                ->orWhereIn('current_holder_id', $ids)
                ->orWhereHas('movements', fn ($m) => $m->whereIn('from_user_id', $ids)->orWhereIn('to_user_id', $ids)->orWhereIn('acted_by_id', $ids));
        };

        $principalIds = $user->currentPrincipals()->pluck('id')->all();
        $registers = static::registerScope($user);
        $auditAll = $user->can(Roles::AUDIT_DOCUMENTS);
        $auditConfidential = $user->can(Roles::AUDIT_CONFIDENTIAL);

        return $query->where(function (Builder $q) use ($user, $inTrail, $principalIds, $registers, $auditAll, $auditConfidential) {
            $q->where(fn ($t) => $inTrail($t, [$user->id]));

            if ($auditConfidential) {
                $q->orWhere('is_confidential', true);
            }

            $q->orWhere(function (Builder $open) use ($user, $inTrail, $principalIds, $registers, $auditAll) {
                $open->where('is_confidential', false)->where(function (Builder $w) use ($user, $inTrail, $principalIds, $registers, $auditAll) {
                    $w->whereHas('recipients', fn ($r) => $r->where('user_id', $user->id));
                    if ($auditAll) {
                        $w->orWhereRaw('1 = 1');
                    }
                    if ($user->isRegistry()) {
                        $w->orWhereIn('type', [DocumentType::Incoming->value, DocumentType::Outgoing->value]);
                    } elseif ($user->isPa()) {
                        // A P.A. keeps their office's letters
                        $w->orWhere(fn ($o) => $o->where('office_id', $user->pa_to_id)
                            ->whereIn('type', [DocumentType::Incoming->value, DocumentType::Outgoing->value]));
                    }
                    if ($principalIds) {
                        $w->orWhere(fn ($t) => $inTrail($t, $principalIds));
                    }
                    if ($registers['directorates']) {
                        $w->orWhereIn('directorate_id', $registers['directorates']);
                    }
                    if ($registers['departments']) {
                        $w->orWhereIn('department_id', $registers['departments']);
                    }
                });
            });
        });
    }

    /**
     * Directorates/departments whose register $user may read.
     *
     * @return array{directorates: int[], departments: int[]}
     */
    public static function registerScope(User $user): array
    {
        $rules = config('eoffice.registers');
        $directorates = [];
        $departments = [];
        if ($rules['heads'] ?? false) {
            $directorates = Directorate::where('head_user_id', $user->id)->pluck('id')->all();
            $departments = Department::idsHeadedBy($user);
        }
        if ($rules['supervising_ed'] ?? false) {
            $directorates = array_merge($directorates, Directorate::where('supervising_ed_id', $user->id)->pluck('id')->all());
        }

        return ['directorates' => array_values(array_unique($directorates)), 'departments' => $departments];
    }

    /** Open documents awaiting $user: held by them, or (non-confidential) by someone who delegated to them. */
    public function scopeInboxFor(Builder $query, User $user): Builder
    {
        $principalIds = $user->currentPrincipals()->pluck('id')->all();

        return $query->open()->where(function (Builder $q) use ($user, $principalIds) {
            $q->where('current_holder_id', $user->id);
            if ($principalIds) {
                $q->orWhere(fn ($p) => $p->whereIn('current_holder_id', $principalIds)->where('is_confidential', false));
            }
        });
    }

    /** Whether $user may open the directorate register page at all. */
    public static function canOpenRegister(User $user): bool
    {
        if ($user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS)) {
            return true;
        }
        $scope = static::registerScope($user);

        return $scope['directorates'] || $scope['departments'];
    }

    /** Open documents the current holder has kept longer than the SLA (working days). */
    public function scopeOverdue(Builder $query, ?int $sla = null): Builder
    {
        $sla ??= (int) Setting::get('sla_working_days', 3);

        return $query->open()->whereNotNull('current_holder_id')
            ->where('held_since', '<', WorkingDays::overdueCutoff($sla));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', DocumentStatus::openValues());
    }

    /** Applies the shared search/filter form. */
    public function scopeFilter(Builder $query, array $f): Builder
    {
        return $query
            ->when($f['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$term}%")->orWhere('subject', 'like', "%{$term}%")))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['urgency'] ?? null, fn ($q, $u) => $q->where('urgency', $u))
            ->when($f['directorate'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($f['department'] ?? null, fn ($q, $d) => $q->where('department_id', $d))
            ->when($f['sender'] ?? null, fn ($q, $s) => $q->whereHas('creator', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('staff_id', $s)))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->whereDate('sent_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->whereDate('sent_at', '<=', $d));
    }

    // ---------------------------------------------------------------- helpers

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /** The Executive Chairman's approval is final: no further approval or rejection. */
    public function isFinallyApproved(): bool
    {
        return $this->status === DocumentStatus::Approved && (bool) $this->finalApprover?->isEc();
    }

    /** Everyone who has been in the movement trail (author, senders, recipients). */
    public function trailUserIds(): Collection
    {
        $ids = collect([$this->created_by, $this->composed_by, $this->current_holder_id]);
        foreach ($this->movements as $m) {
            $ids->push($m->from_user_id, $m->acted_by_id, $m->to_user_id);
        }

        return $ids->filter()->unique()->values();
    }

    /** Earlier people a holder may return the document to (author and anyone who held it). */
    public function earlierHolders(): Collection
    {
        $ids = collect([$this->created_by]);
        foreach ($this->movements as $m) {
            if ($m->action->transfersHolder()) {
                $ids->push($m->from_user_id, $m->to_user_id);
            }
        }
        $ids = $ids->filter()->unique()->reject(fn ($id) => $id === $this->current_holder_id);

        return User::whereIn('id', $ids)->orderBy('name')->get();
    }

    /** Working days the current holder has had it. */
    public function daysPending(): int
    {
        return $this->held_since ? WorkingDays::between($this->held_since, now()) : 0;
    }

    public function isOverdue(?int $sla = null): bool
    {
        $sla ??= (int) Setting::get('sla_working_days', 3);

        return $this->isOpen() && $this->daysPending() > $sla;
    }

    /** Planned route users (through chain then addressee), for the chain preview. */
    public function plannedRoute(): Collection
    {
        $ids = array_values(array_filter(array_merge($this->through_ids ?? [], [$this->addressed_to_id])));
        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $users[$id] ?? null)->filter()->values();
    }

    public function displayReference(): string
    {
        return $this->reference ?? 'Draft #'.$this->id;
    }
}
