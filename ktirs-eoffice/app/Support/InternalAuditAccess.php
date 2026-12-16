<?php

namespace App\Support;

use App\Enums\EngagementStatus;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\AuditRisk;
use App\Models\Directorate;
use App\Models\InternalAuditFinding;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who does what in Internal Audit. Internal auditors (the "do" permission) conduct audits, issue
 * queries, record findings, verify actions and check vouchers before payment. Managers (the head
 * of the Internal Audit Unit and the manager role) also prepare the audit programme, assign and
 * close audits, close or refer queries to the EC and record risks management has accepted. The EC
 * approves the programme and reads everything, as does anyone with the view permission.
 *
 * On the audited side, the head of a department and the ED over it see the audits of that
 * department (once fieldwork starts), the queries to it and its findings; the officer a query is
 * addressed to and the officer who owns an agreed action see theirs. The head of the department
 * (or the officer addressed) replies to queries; the head gives management's response to findings,
 * and the head or the action's owner reports it done.
 */
final class InternalAuditAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.internal_audit_department', 'IAU'))->first();
    }

    public static function isManager(User $user): bool
    {
        return $user->can(Roles::MANAGE_INTERNAL_AUDIT) || (($d = self::department()) && $d->head_user_id === $user->id);
    }

    public static function isAuditor(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::DO_INTERNAL_AUDIT);
    }

    public static function seesAll(User $user): bool
    {
        return self::isAuditor($user) || $user->isEc() || $user->can(Roles::VIEW_INTERNAL_AUDIT);
    }

    /** Departments $user heads, or supervises as ED. @return int[] */
    public static function unitIds(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->all();
    }

    /** Departments $user heads (who answers for them). @return int[] */
    public static function headedIds(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->pluck('id')->all();
    }

    public static function isHeadOf(User $user, ?int $directorateId): bool
    {
        return $directorateId !== null && in_array($directorateId, self::headedIds($user), true);
    }

    // Audits

    public static function scopeEngagements(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        return $query->whereIn('directorate_id', self::unitIds($user) ?: [0])
            ->whereNotIn('status', [EngagementStatus::Planned->value, EngagementStatus::Cancelled->value]);
    }

    public static function canSeeEngagement(User $user, AuditEngagement $e): bool
    {
        return self::seesAll($user) || (in_array($e->directorate_id, self::unitIds($user), true)
            && ! in_array($e->status, [EngagementStatus::Planned, EngagementStatus::Cancelled], true));
    }

    // Queries

    public static function scopeQueries(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $units = self::unitIds($user);

        return $query->where(fn ($q) => $q->where('addressed_to', $user->id)->orWhereIn('directorate_id', $units ?: [0]));
    }

    public static function canSeeQuery(User $user, AuditQuery $q): bool
    {
        return self::seesAll($user) || $q->addressed_to === $user->id || in_array($q->directorate_id, self::unitIds($user), true);
    }

    /** The officer addressed or the head of the department replies. */
    public static function canReply(User $user, AuditQuery $q): bool
    {
        return $q->addressed_to === $user->id || self::isHeadOf($user, $q->directorate_id);
    }

    // Findings

    public static function scopeFindings(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $units = self::unitIds($user);

        return $query->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('directorate_id', $units ?: [0]));
    }

    public static function canSeeFinding(User $user, InternalAuditFinding $f): bool
    {
        return self::seesAll($user) || $f->owner_id === $user->id || in_array($f->directorate_id, self::unitIds($user), true);
    }

    /** Management's response comes from the head of the department. */
    public static function canRespond(User $user, InternalAuditFinding $f): bool
    {
        return self::isHeadOf($user, $f->directorate_id);
    }

    /** The head or the officer who owns the action reports it done. */
    public static function canReportDone(User $user, InternalAuditFinding $f): bool
    {
        return $f->owner_id === $user->id || self::isHeadOf($user, $f->directorate_id);
    }

    // Risk register

    /** Internal Audit and those who read everything see the whole register; heads and EDs see their departments' risks, owners their own. */
    public static function scopeRisks(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $units = self::unitIds($user);

        return $query->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('directorate_id', $units ?: [0]));
    }

    public static function canSeeRisk(User $user, AuditRisk $r): bool
    {
        return self::seesAll($user) || $r->owner_id === $user->id || in_array($r->directorate_id, self::unitIds($user), true);
    }

    /** The risk's owner, or the head of its department, reports what is being done about it. */
    public static function canUpdateRisk(User $user, AuditRisk $r): bool
    {
        return $r->owner_id === $user->id || self::isHeadOf($user, $r->directorate_id);
    }

    /** Sees the Internal audit menu: auditors, the EC, and anyone with audits, queries or findings of their own. */
    public static function seesMenu(User $user): bool
    {
        return self::seesAll($user) || self::unitIds($user) !== []
            || AuditQuery::where('addressed_to', $user->id)->exists() || InternalAuditFinding::where('owner_id', $user->id)->exists()
            || AuditRisk::where('owner_id', $user->id)->exists();
    }

    /** Internal auditors who take audits (not the EC). @return Collection<int, User> */
    public static function team(): Collection
    {
        $head = self::department()?->head_user_id;

        return User::active()->permission([Roles::DO_INTERNAL_AUDIT, Roles::MANAGE_INTERNAL_AUDIT])->get()
            ->merge(User::active()->whereKey($head ?? 0)->get())->reject(fn (User $u) => $u->isEc())->unique('id')->sortBy('name')->values();
    }

    /** Managers: told of replies, escalations and what is overdue. @return Collection<int, User> */
    public static function managers(): Collection
    {
        $head = self::department()?->head_user_id;

        return User::active()->permission(Roles::MANAGE_INTERNAL_AUDIT)->get()
            ->merge(User::active()->whereKey($head ?? 0)->get())->reject(fn (User $u) => $u->isEc())->unique('id')->values();
    }
}
