<?php

namespace App\Support;

use App\Enums\AuditStatus;
use App\Enums\EnforcementStatus;
use App\Models\AuditCase;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\EnforcementCase;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalMatter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who works on legal matters. Legal advice and court matters are privileged, so the circle is
 * small. Any member of staff asks Legal for advice and sees their own requests; the heads of their
 * department or unit see their people's. Legal officers (the "do" permission) conduct matters,
 * give advice and keep the agreements register. Managers (the EC, the Director of Legal Services,
 * the manager role) also assign matters and requests, close and reopen matters and terminate
 * agreements. The ED over Legal Services and anyone with the view permission read everything.
 * The head of a department reads the matters and agreements of that department; Tax Audit's
 * managers read the matters opened on the cases they referred. Auditors are not given access.
 */
final class LegalAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.legal_department', 'LSD'))->first();
    }

    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_LEGAL) || (($d = self::department()) && $d->head_user_id === $user->id);
    }

    /** Conducts matters, gives advice, keeps the agreements register. */
    public static function isOfficer(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::DO_LEGAL);
    }

    public static function seesAll(User $user): bool
    {
        return self::isOfficer($user) || $user->can(Roles::VIEW_LEGAL) || (($d = self::department()) && $d->supervising_ed_id === $user->id);
    }

    /** @return int[] */
    public static function headedDirectorateIds(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->pluck('id')->all();
    }

    /** Units $user heads, with the units and desks under them. @return int[] */
    public static function headedUnitIds(User $user): array
    {
        $units = Department::where('head_user_id', $user->id)->pluck('id');

        return $units->isEmpty() ? [] : $units->merge(Department::whereIn('parent_id', $units)->pluck('id'))->unique()->values()->all();
    }

    /** Tax Audit's managers and those who read all of tax audit follow the matters on their referrals. */
    private static function followsReferrals(User $user): bool
    {
        return TaxAuditAccess::seesAll($user);
    }

    public static function scopeMatters(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = self::headedDirectorateIds($user);
        $referrals = self::followsReferrals($user);

        return $query->where(function ($q) use ($dirs, $referrals) {
            $q->whereIn('directorate_id', $dirs ?: [0]);
            if ($referrals) {
                $q->orWhereNotNull('audit_case_id')->orWhereNotNull('enforcement_case_id');
            }
        });
    }

    public static function canSeeMatter(User $user, LegalMatter $matter): bool
    {
        return self::seesAll($user) || in_array($matter->directorate_id, self::headedDirectorateIds($user), true)
            || ($matter->fromReferral() && self::followsReferrals($user));
    }

    /** Whether the Matters page shows at all. */
    public static function seesMatters(User $user): bool
    {
        return self::seesAll($user) || self::scopeMatters(LegalMatter::query(), $user)->exists();
    }

    /** Requests for advice $user may read: their own, those they handle, their department's or unit's, or all. */
    public static function scopeAdvice(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = self::headedDirectorateIds($user);
        $units = self::headedUnitIds($user);

        return $query->where(function ($q) use ($user, $dirs, $units) {
            $q->where('requester_id', $user->id)->orWhere('created_by', $user->id)->orWhere('assigned_to', $user->id);
            if ($dirs) {
                $q->orWhereIn('directorate_id', $dirs);
            }
            if ($units) {
                $q->orWhereIn('department_id', $units);
            }
        });
    }

    public static function canSeeAdvice(User $user, LegalAdviceRequest $advice): bool
    {
        return self::seesAll($user) || in_array($user->id, [$advice->requester_id, $advice->created_by, $advice->assigned_to], true)
            || in_array($advice->directorate_id, self::headedDirectorateIds($user), true) || in_array($advice->department_id, self::headedUnitIds($user), true);
    }

    /** Reads requests for advice beyond their own, and the advice report. */
    public static function seesUnitAdvice(User $user): bool
    {
        return self::seesAll($user) || self::headedDirectorateIds($user) !== [] || self::headedUnitIds($user) !== [];
    }

    public static function scopeAgreements(Builder $query, User $user): Builder
    {
        return self::seesAll($user) ? $query : $query->whereIn('directorate_id', self::headedDirectorateIds($user) ?: [0]);
    }

    public static function canSeeAgreement(User $user, LegalAgreement $agreement): bool
    {
        return self::seesAll($user) || in_array($agreement->directorate_id, self::headedDirectorateIds($user), true);
    }

    public static function seesAgreements(User $user): bool
    {
        return self::seesAll($user) || self::headedDirectorateIds($user) !== [];
    }

    /** Audit cases referred to Legal with no matter opened on them yet. */
    public static function auditReferrals(): Builder
    {
        return AuditCase::where('status', AuditStatus::Legal->value)
            ->whereNotIn('id', LegalMatter::whereNotNull('audit_case_id')->select('audit_case_id'));
    }

    /** Enforcement cases referred to Legal with no matter opened on them yet. */
    public static function enforcementReferrals(): Builder
    {
        return EnforcementCase::where('status', EnforcementStatus::Legal->value)
            ->whereNotIn('id', LegalMatter::whereNotNull('enforcement_case_id')->select('enforcement_case_id'));
    }

    /** Legal staff who take matters and requests: officers and managers (not the EC). @return Collection<int, User> */
    public static function team(): Collection
    {
        $head = self::department()?->head_user_id;

        return User::active()->permission([Roles::DO_LEGAL, Roles::MANAGE_LEGAL])->get()
            ->merge(User::active()->whereKey($head ?? 0)->get())->reject(fn (User $u) => $u->isEc())->unique('id')->sortBy('name')->values();
    }

    /** Managers to tell of new requests, referrals and what is overdue (not the EC). @return Collection<int, User> */
    public static function managers(): Collection
    {
        $head = self::department()?->head_user_id;

        return User::active()->permission(Roles::MANAGE_LEGAL)->get()
            ->merge(User::active()->whereKey($head ?? 0)->get())->reject(fn (User $u) => $u->isEc())->unique('id')->values();
    }
}
