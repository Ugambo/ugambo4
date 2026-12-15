<?php

namespace App\Models;

use App\Enums\Rank;
use App\Support\FinanceAccess;
use App\Support\IctAccess;
use App\Support\LegalAccess;
use App\Support\RevenueAccess;
use App\Support\RoadTaxAccess;
use App\Support\Roles;
use App\Support\TaxAdminAccess;
use App\Support\TaxAuditAccess;
use App\Support\TaxpayerServiceAccess;
use App\Support\TransportAccess;
use App\Support\UserSessions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable, SoftDeletes;

    protected $fillable = [
        'staff_id',
        'name',
        'email',
        'phone',
        'rank',
        'directorate_id',
        'department_id',
        'designation',
        'is_active',
        'must_change_password',
        'email_notifications',
        'sms_alerts',
        'password',
    ];

    /** Office of a P.A., worked out once per request. */
    private ?array $paOfficeCache = null;

    protected $hidden = [
        'password',
        'remember_token',
        'signing_pin',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected static function booted(): void
    {
        // A new password, or a deactivated account, signs the person out everywhere else
        static::updated(function (User $user) {
            if ($user->wasChanged('password') || ($user->wasChanged('is_active') && ! $user->is_active)) {
                UserSessions::endOthers($user);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'rank' => Rank::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'email_notifications' => 'boolean',
            'sms_alerts' => 'boolean',
            'signature_updated_at' => 'datetime',
            'pin_set_at' => 'datetime',
        ];
    }

    public function hasSignature(): bool
    {
        return (bool) $this->signature_path;
    }

    public function hasSigningPin(): bool
    {
        return (bool) $this->signing_pin;
    }

    // ---------------------------------------------------------------- relations

    public function staffRecord(): HasOne
    {
        return $this->hasOne(StaffRecord::class);
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Delegations where this user acts for someone else. */
    public function delegationsReceived(): HasMany
    {
        return $this->hasMany(Delegation::class, 'delegate_id');
    }

    /** Delegations where someone else acts for this user. */
    public function delegationsGiven(): HasMany
    {
        return $this->hasMany(Delegation::class, 'principal_id');
    }

    // ---------------------------------------------------------------- scopes

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOfRank(Builder $query, Rank $rank): Builder
    {
        return $query->where('rank', $rank->value);
    }

    // ---------------------------------------------------------------- rank helpers

    public function rankLevel(): int
    {
        return $this->rank->level();
    }

    public function isEc(): bool
    {
        return $this->rank === Rank::ExecutiveChairman;
    }

    public function isEd(): bool
    {
        return $this->rank === Rank::ExecutiveDirector;
    }

    /** EC and EDs see organisation-wide figures on the dashboard. */
    public function isExecutive(): bool
    {
        return $this->isEc() || $this->isEd();
    }

    public function canApprove(): bool
    {
        return $this->rank->canApprove();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Roles::SUPER_ADMIN);
    }

    public function isHr(): bool
    {
        return $this->hasRole(Roles::HR);
    }

    /** Registry/records officer: logs incoming letters and runs dispatch. */
    public function isRegistry(): bool
    {
        return $this->can(Roles::MANAGE_REGISTRY);
    }

    /** Keeps the file register: opens files, issues and receives them, any file. */
    public function isFileManager(): bool
    {
        return $this->can(Roles::MANAGE_FILES);
    }

    /** Keeps the stores (storekeeper role). */
    public function canManageStores(): bool
    {
        return $this->can(Roles::MANAGE_STORES);
    }

    /** Stores whose adjustments and count differences this person approves. @return int[] */
    public function approvesStores(): array
    {
        return $this->approvesStoresCache ??= Store::with('directorate.head')->get()->filter(fn (Store $s) => $s->approver()?->is($this))->pluck('id')->values()->all();
    }

    /** @var int[]|null memo for approvesStores() within a request */
    private ?array $approvesStoresCache = null;

    /** May open the stores: storekeepers, stores auditors, the EC, and Directors who approve for a store. */
    public function canSeeStores(): bool
    {
        return $this->canManageStores() || $this->can(Roles::VIEW_STORES) || $this->isEc() || $this->approvesStores() !== [];
    }

    /** May open the Revenue pages (returns, targets, reports) for at least one office. */
    public function canSeeRevenue(): bool
    {
        return $this->canSeeRevenueCache ??= RevenueAccess::hasAny($this);
    }

    private ?bool $canSeeRevenueCache = null;

    /** Sees the Finance menu: Finance & Accounts, auditors, the EC, and Directors and EDs for their own budgets. */
    public function canSeeFinance(): bool
    {
        return $this->canSeeFinanceCache ??= FinanceAccess::hasAny($this);
    }

    private ?bool $canSeeFinanceCache = null;

    /** Sees the Tax audit menu: Tax Audit & Compliance, its ED, the EC, case teams, and Legal for cases referred to it. */
    public function canSeeTaxAudit(): bool
    {
        return $this->canSeeTaxAuditCache ??= TaxAuditAccess::hasAny($this);
    }

    private ?bool $canSeeTaxAuditCache = null;

    /** Sees the Road taxes menu: road taxes staff and managers, the heads over an office, Revenue Accounting, auditors, the EC. */
    public function canSeeRoadTaxes(): bool
    {
        return $this->canSeeRoadTaxesCache ??= RoadTaxAccess::hasAny($this);
    }

    private ?bool $canSeeRoadTaxesCache = null;

    public function canSeeTaxAdmin(): bool
    {
        return $this->canSeeTaxAdminCache ??= TaxAdminAccess::hasAny($this);
    }

    private ?bool $canSeeTaxAdminCache = null;

    /** The taxpayer register: tax administration, and Tax Audit (read only, every office). */
    public function canSeeTaxpayers(): bool
    {
        return $this->canSeeTaxAdmin() || $this->readsAllTaxpayers();
    }

    /** Tax Audit's read of every taxpayer (the view taxpayers permission, or Tax Audit's managers). */
    public function readsAllTaxpayers(): bool
    {
        return $this->can(Roles::VIEW_TAXPAYERS) || TaxAuditAccess::isManager($this);
    }

    /** Sees the Taxpayer Service module (an office, or every office). Cases referred to anyone else show under "Cases referred to me". */
    public function canSeeTaxpayerService(): bool
    {
        return $this->canSeeTaxpayerServiceCache ??= TaxpayerServiceAccess::hasAny($this);
    }

    private ?bool $canSeeTaxpayerServiceCache = null;

    /** Reads the ICT asset register and requests beyond their own (ICT staff, auditors, heads of department or unit). */
    public function canSeeIctRegister(): bool
    {
        return $this->canSeeIctRegisterCache ??= IctAccess::seesRegister($this);
    }

    private ?bool $canSeeIctRegisterCache = null;

    /** Reads all of ICT: the whole register, every request, licences (ICT staff, auditors, the ED over ICT). */
    public function canSeeAllIct(): bool
    {
        return $this->canSeeAllIctCache ??= IctAccess::seesAll($this);
    }

    private ?bool $canSeeAllIctCache = null;

    /** Works the ICT help desk and keeps the register. */
    public function isIctOfficer(): bool
    {
        return $this->isIctOfficerCache ??= IctAccess::isOfficer($this);
    }

    private ?bool $isIctOfficerCache = null;

    /** Reads the whole fleet, every trip, fuel and maintenance (transport staff, auditors, the ED over Administration). */
    public function canSeeAllTransport(): bool
    {
        return $this->canSeeAllTransportCache ??= TransportAccess::seesAll($this);
    }

    private ?bool $canSeeAllTransportCache = null;

    /** Reads vehicle requests beyond their own (transport staff, auditors, heads of department or unit), and the trips report. */
    public function canSeeUnitTrips(): bool
    {
        return $this->canSeeUnitTripsCache ??= TransportAccess::seesUnitTrips($this);
    }

    private ?bool $canSeeUnitTripsCache = null;

    /** Allocates vehicles and drivers and keeps the fleet records. */
    public function isTransportOfficer(): bool
    {
        return $this->isTransportOfficerCache ??= TransportAccess::isOfficer($this);
    }

    private ?bool $isTransportOfficerCache = null;

    /** Conducts matters, gives legal advice and keeps the agreements register. */
    public function isLegalOfficer(): bool
    {
        return $this->isLegalOfficerCache ??= LegalAccess::isOfficer($this);
    }

    private ?bool $isLegalOfficerCache = null;

    /** Reads every matter, request for advice and agreement (Legal staff, the ED over Legal Services). */
    public function canSeeAllLegal(): bool
    {
        return $this->canSeeAllLegalCache ??= LegalAccess::seesAll($this);
    }

    private ?bool $canSeeAllLegalCache = null;

    /** Sees the Matters page: Legal, the heads of the departments matters concern, Tax Audit for its referrals. */
    public function canSeeLegalMatters(): bool
    {
        return $this->canSeeLegalMattersCache ??= LegalAccess::seesMatters($this);
    }

    private ?bool $canSeeLegalMattersCache = null;

    public function canManageFinance(): bool
    {
        return $this->can(Roles::MANAGE_FINANCE);
    }

    public function canManageRevenue(): bool
    {
        return $this->can(Roles::MANAGE_REVENUE);
    }

    /** May open the incoming and dispatch registers (Registry, P.A.s, the EC, auditors). */
    public function canSeeRegistry(): bool
    {
        return $this->isRegistry() || $this->isPa() || $this->isEc() || $this->can(Roles::AUDIT_DOCUMENTS);
    }

    /** Logs incoming letters: central Registry, or a P.A. for their own office. */
    public function canLogLetters(): bool
    {
        return $this->isRegistry() || $this->isPa();
    }

    // ---------------------------------------------------------------- P.A. offices

    /** The EC or ED this person is P.A. to. */
    public function paTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pa_to_id');
    }

    public function isPa(): bool
    {
        return $this->pa_to_id !== null;
    }

    /**
     * The office a P.A. runs: the directorates their ED supervises, or for the
     * EC's office, things with no directorate and directorates with no ED.
     *
     * @return array{ec: bool, directorates: int[]}
     */
    public function paOffice(): array
    {
        if (! $this->isPa() || ! $this->paTo) {
            return ['ec' => false, 'directorates' => []];
        }

        return $this->paOfficeCache ??= [
            'ec' => $this->paTo->isEc(),
            // The EC's office also takes directorates no ED supervises
            'directorates' => Directorate::when($this->paTo->isEd(),
                fn ($q) => $q->where('supervising_ed_id', $this->pa_to_id),
                fn ($q) => $q->whereNull('supervising_ed_id'))->pluck('id')->all(),
        ];
    }

    /**
     * A P.A. who is not also Registry, the EC or an auditor sees only their own
     * office's letters and dispatches in the registers.
     */
    public function seesOnlyOwnOffice(): bool
    {
        return $this->isPa() && ! $this->isRegistry() && ! $this->isEc() && ! $this->can(Roles::AUDIT_DOCUMENTS);
    }

    /** Whether something belonging to this directorate (null = the EC's office) is in this P.A.'s office. */
    public function paCovers(?int $directorateId): bool
    {
        $office = $this->paOffice();

        return $directorateId === null ? $office['ec'] : in_array($directorateId, $office['directorates'], true);
    }

    // ---------------------------------------------------------------- circulars

    /** The EC, EDs, Directors and HR issue circulars. */
    public function canIssueCirculars(): bool
    {
        return $this->isExecutive() || $this->rank === Rank::Director || $this->isHr();
    }

    /**
     * People this person may write a circular for: themselves, the principal
     * they are P.A. to, and anyone who has delegated to them.
     *
     * @return Collection<int, User>
     */
    public function circularIssuers(): Collection
    {
        return collect([$this])->merge($this->currentPrincipals())->push($this->paTo)
            ->filter(fn (?User $u) => $u && $u->is_active && $u->canIssueCirculars())->unique('id')->values();
    }

    /** Admin and EC may read the audit log. */
    public function canViewAuditLog(): bool
    {
        return $this->isEc() || $this->can(Roles::VIEW_AUDIT_LOG);
    }

    // ---------------------------------------------------------------- delegation

    /**
     * Users this person may act for today (through a current delegation).
     *
     * @return Collection<int, User>
     */
    public function currentPrincipals(): Collection
    {
        return User::query()
            ->active()
            ->whereIn('id', $this->delegationsReceived()->current()->pluck('principal_id'))
            ->get();
    }

    public function canActFor(User $principal): bool
    {
        if ($principal->is($this)) {
            return true;
        }

        return $this->delegationsReceived()->current()->where('principal_id', $principal->id)->exists();
    }

    // ---------------------------------------------------------------- display

    /** e.g. "Aisha Bello (Director, Field Operations)" */
    public function displayLabel(): string
    {
        $parts = array_filter([$this->designation ?: $this->rank->label(), $this->directorate?->abbreviation]);

        return $this->name.($parts ? ' ('.implode(', ', $parts).')' : '');
    }

    /** What the person's work covers, for the badge under their name in the sidebar. */
    public function scopeLabel(): string
    {
        if ($this->rank === Rank::ExecutiveChairman) {
            return 'Whole Service';
        }
        if ($this->rank === Rank::ExecutiveDirector) {
            return ExecutiveDirectorate::where('ed_user_id', $this->id)->value('name') ?? 'Executive Directorate';
        }

        return $this->department?->name ?? $this->directorate?->name ?? 'Whole Service';
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $first = mb_substr($words[0] ?? '', 0, 1);
        $last = count($words) > 1 ? mb_substr(end($words), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['staff_id', 'name', 'email', 'phone', 'rank', 'directorate_id', 'department_id', 'designation', 'is_active', 'email_notifications'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('admin');
    }
}
