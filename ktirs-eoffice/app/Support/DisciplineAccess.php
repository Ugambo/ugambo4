<?php

namespace App\Support;

use App\Enums\DisciplinePenalty;
use App\Enums\DisciplineStatus;
use App\Enums\Rank;
use App\Models\DisciplinaryCase;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who sees and does what in a disciplinary case. Cases are confidential.
 *  - A query is issued to an officer in service by their head (unit head, Director or ED over them), or by a
 *    discipline officer, the head of Human Capital Management or the EC. Nobody queries themselves or the EC.
 *  - The officer sees their own case: the query, their reply, the hearing they are invited to, the decision
 *    and their appeal; never the internal notes, the panel's report or what it recommended.
 *  - The issuer, the panel, whoever decides, the heads over the officer, discipline officers, the head of
 *    Human Capital Management and the EC see the whole case.
 *  - The head of Human Capital Management decides the minor penalties; any other penalty, a case on an officer
 *    of Director rank or above, and a query the head of Human Capital Management issued, go to the EC. Appeals go to the EC.
 * Someone who is the subject of a case has none of the officer's powers over it.
 */
final class DisciplineAccess
{
    public static function isOfficer(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_DISCIPLINE) || HrAccess::department()?->head_user_id === $user->id;
    }

    /** Discipline officers and the head of Human Capital Management. @return Collection<int, User> */
    public static function officers(): Collection
    {
        $ids = User::active()->permission(Roles::MANAGE_DISCIPLINE)->pluck('id')->merge(array_filter([HrAccess::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->get();
    }

    public static function isSubject(User $user, DisciplinaryCase $case): bool
    {
        return $case->user_id === $user->id;
    }

    /** May $user query $staff? */
    public static function canIssue(User $user, StaffRecord $staff): bool
    {
        if ($staff->user_id === $user->id || $staff->rank === Rank::ExecutiveChairman || ! $staff->status?->allowsLogin()) {
            return false;
        }

        return self::isOfficer($user) || HrAccess::isOver($user, $staff);
    }

    /** Anyone who may issue a query to someone. */
    public static function issuesAny(User $user): bool
    {
        return self::isOfficer($user) || HrAccess::headsAny($user);
    }

    /** Who decides a case ending in $penalty: hcm (the head of Human Capital Management) or ec. */
    public static function levelFor(DisciplinaryCase $case, DisciplinePenalty $penalty): string
    {
        $head = HrAccess::department()?->head_user_id;
        $senior = $case->staff?->rank && $case->staff->rank->level() <= Rank::Director->level();

        return ! $penalty->isMinor() || $senior || ! $head || $head === $case->issued_by || $head === $case->user_id ? 'ec' : 'hcm';
    }

    public static function deciderFor(string $level): ?User
    {
        return $level === 'ec' ? HrAccess::chairman() : HrAccess::head();
    }

    public static function canSee(User $user, DisciplinaryCase $case): bool
    {
        return self::isSubject($user, $case) || self::seesWhole($user, $case);
    }

    /** The whole case, with internal notes and the panel's report: everyone concerned except the officer. */
    public static function seesWhole(User $user, DisciplinaryCase $case): bool
    {
        if (self::isSubject($user, $case)) {
            return false;
        }

        return self::isOfficer($user) || in_array($user->id, array_filter([$case->issued_by, $case->panel_chair_id, $case->decided_by, $case->appeal_decided_by]), true)
            || $case->panel->contains('id', $user->id)
            || in_array((int) $case->directorate_id, HrAccess::directorateIds($user), true)
            || ($case->department_id && in_array((int) $case->department_id, HrAccess::unitIds($user), true));
    }

    /** Cases $user may open. */
    public static function scope(Builder $query, User $user): Builder
    {
        if (self::isOfficer($user)) {
            return $query;
        }
        $dirs = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $query->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('issued_by', $user->id)->orWhere('panel_chair_id', $user->id)
            ->orWhere('decided_by', $user->id)->orWhere('appeal_decided_by', $user->id)
            ->orWhereHas('panel', fn ($p) => $p->whereKey($user->id))
            ->orWhereIn('directorate_id', $dirs ?: [0])
            ->orWhereIn('department_id', $units ?: [0]));
    }

    public static function seesAny(User $user): bool
    {
        return self::issuesAny($user) || self::scope(DisciplinaryCase::query(), $user)->exists();
    }

    public static function canReply(User $user, DisciplinaryCase $case): bool
    {
        return $case->status === DisciplineStatus::Query && (self::isSubject($user, $case) || self::canRecordForOfficer($user, $case));
    }

    /** A discipline officer records a reply or an appeal the officer gave on paper. */
    public static function canRecordForOfficer(User $user, DisciplinaryCase $case): bool
    {
        return ! self::isSubject($user, $case) && self::isOfficer($user);
    }

    public static function canConsider(User $user, DisciplinaryCase $case): bool
    {
        $ready = $case->status === DisciplineStatus::Replied || $case->isReplyOverdue();

        return $ready && ! self::isSubject($user, $case) && ($case->issued_by === $user->id || self::isOfficer($user));
    }

    public static function canSetPanel(User $user, DisciplinaryCase $case): bool
    {
        return $case->status === DisciplineStatus::Panel && ! self::isSubject($user, $case) && self::isOfficer($user);
    }

    public static function canReportPanel(User $user, DisciplinaryCase $case): bool
    {
        return $case->status === DisciplineStatus::Panel && $case->panel_chair_id && $case->hearing_on && ! self::isSubject($user, $case)
            && ($case->panel_chair_id === $user->id || self::isOfficer($user));
    }

    public static function canDecide(User $user, DisciplinaryCase $case): bool
    {
        if ($case->status !== DisciplineStatus::Decision || self::isSubject($user, $case)) {
            return false;
        }

        return $user->isEc() || ($case->decision_level === 'hcm' && HrAccess::department()?->head_user_id === $user->id);
    }

    public static function canAppeal(User $user, DisciplinaryCase $case): bool
    {
        return $case->status === DisciplineStatus::Decided && $case->appeal_due_on && ! $case->appeal_due_on->lt(today())
            && (self::isSubject($user, $case) || self::canRecordForOfficer($user, $case));
    }

    public static function canDecideAppeal(User $user, DisciplinaryCase $case): bool
    {
        return $case->status === DisciplineStatus::Appeal && $user->isEc() && ! self::isSubject($user, $case);
    }

    public static function canWithdraw(User $user, DisciplinaryCase $case): bool
    {
        return in_array($case->status, [DisciplineStatus::Query, DisciplineStatus::Replied, DisciplineStatus::Panel], true)
            && ! self::isSubject($user, $case) && ($case->issued_by === $user->id || self::isOfficer($user));
    }

    /** Cases waiting for $user to act on (not their own: a query to them is waiting for their reply instead). */
    public static function awaiting(Builder $query, User $user): Builder
    {
        $officer = self::isOfficer($user);
        $hcmHead = HrAccess::department()?->head_user_id === $user->id;

        return $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->where(function ($q) use ($user, $officer, $hcmHead) {
            $q->where(fn ($r) => $r->where('status', DisciplineStatus::Replied->value)->when(! $officer, fn ($w) => $w->where('issued_by', $user->id)))
                ->orWhere(fn ($r) => $r->where('status', DisciplineStatus::Panel->value)->where(fn ($w) => $w->where('panel_chair_id', $user->id)
                    ->when($officer, fn ($o) => $o->orWhereNull('panel_chair_id'))));
            if ($user->isEc()) {
                $q->orWhere(fn ($r) => $r->where('status', DisciplineStatus::Decision->value)->where('decision_level', 'ec'))
                    ->orWhere('status', DisciplineStatus::Appeal->value);
            } elseif ($hcmHead) {
                $q->orWhere(fn ($r) => $r->where('status', DisciplineStatus::Decision->value)->where('decision_level', 'hcm'));
            }
        });
    }
}
