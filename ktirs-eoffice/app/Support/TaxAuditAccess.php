<?php

namespace App\Support;

use App\Enums\AuditStatus;
use App\Enums\EnforcementStatus;
use App\Models\AuditCase;
use App\Models\Directorate;
use App\Models\EnforcementCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and works on Tax Audit & Compliance. Taxpayers' affairs are confidential, so
 * this is narrower than other modules:
 *  - managers (the Director of Tax Audit & Compliance, the EC, and anyone with the tax
 *    audit manager role) approve plans, assign teams, close cases and refer them to Legal;
 *  - tax auditors (role) see every case and work on those they are on the team of, keep
 *    compliance visits and the employers' returns tracker;
 *  - the ED over the department, and anyone given "view tax audit", read everything;
 *  - anyone else on a case's team sees that case; the head of Legal Services sees cases
 *    referred to Legal; an officer sees the enforcement cases they are responsible for.
 */
final class TaxAuditAccess
{
    public static function department(): ?Directorate
    {
        return self::lookup((string) config('eoffice.tax_audit_department', 'TACD'));
    }

    public static function legalDepartment(): ?Directorate
    {
        return self::lookup((string) config('eoffice.legal_department', 'LSD'));
    }

    private static function lookup(string $code): ?Directorate
    {
        return once(fn () => Directorate::where('abbreviation', $code)->first());
    }

    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_TAX_AUDIT)
            || (($d = self::department()) && $d->head_user_id === $user->id);
    }

    public static function isAuditor(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::DO_TAX_AUDIT);
    }

    /** Reads every case, enforcement case and employer return. */
    public static function seesAll(User $user): bool
    {
        return self::isAuditor($user) || $user->can(Roles::VIEW_TAX_AUDIT)
            || (($d = self::department()) && $d->supervising_ed_id === $user->id);
    }

    /** Legal Services (its Director, legal officers and managers) read the cases referred to it. */
    public static function isLegalHead(User $user): bool
    {
        return LegalAccess::isOfficer($user);
    }

    public static function scopeCases(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('lead_id', $user->id)
            ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id))
            ->when(self::isLegalHead($user), fn ($w) => $w->orWhereNotNull('referred_on')));
    }

    public static function canSeeCase(User $user, AuditCase $case): bool
    {
        return self::seesAll($user) || $case->isMember($user) || (self::isLegalHead($user) && $case->referred_on !== null);
    }

    /** Records visits, documents, findings, responses and payments on the case. */
    public static function canWorkOn(User $user, AuditCase $case): bool
    {
        return $case->status !== AuditStatus::Closed && (self::isManager($user) || $case->isMember($user));
    }

    public static function scopeEnforcement(Builder $query, User $user): Builder
    {
        return self::seesAll($user) ? $query : $query->where(fn ($q) => $q->where('officer_id', $user->id)
            ->when(self::isLegalHead($user), fn ($w) => $w->orWhere('status', EnforcementStatus::Legal->value)));
    }

    public static function canSeeEnforcement(User $user, EnforcementCase $case): bool
    {
        return self::seesAll($user) || $case->officer_id === $user->id || (self::isLegalHead($user) && $case->status === EnforcementStatus::Legal);
    }

    public static function canWorkOnEnforcement(User $user, EnforcementCase $case): bool
    {
        return self::isAuditor($user) || $case->officer_id === $user->id;
    }

    /** Whether the Tax audit menu shows at all. */
    public static function hasAny(User $user): bool
    {
        return self::seesAll($user)
            || AuditCase::where('lead_id', $user->id)->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id))->exists()
            || EnforcementCase::where('officer_id', $user->id)->exists()
            || (self::isLegalHead($user) && (AuditCase::whereNotNull('referred_on')->exists() || EnforcementCase::where('status', EnforcementStatus::Legal->value)->exists()));
    }
}
