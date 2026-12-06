<?php

namespace App\Models;

use App\Enums\Rank;
use App\Support\Roles;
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
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'signing_pin',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'rank' => Rank::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'email_notifications' => 'boolean',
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

    /** May open the incoming and dispatch registers (Registry, the EC, auditors). */
    /** Keeps the file register: opens files, issues and receives them, any file. */
    public function isFileManager(): bool
    {
        return $this->can(Roles::MANAGE_FILES);
    }

    public function canSeeRegistry(): bool
    {
        return $this->isRegistry() || $this->isEc() || $this->can(Roles::AUDIT_DOCUMENTS);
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

    /** e.g. "Aisha Bello (Director, Directorate A)" */
    public function displayLabel(): string
    {
        $parts = array_filter([$this->designation ?: $this->rank->label(), $this->directorate?->abbreviation]);

        return $this->name.($parts ? ' ('.implode(', ', $parts).')' : '');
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
