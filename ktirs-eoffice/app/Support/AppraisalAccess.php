<?php

namespace App\Support;

use App\Enums\AppraisalStatus;
use App\Enums\PromotionCandidateStatus;
use App\Enums\Rank;
use App\Models\Appraisal;
use App\Models\PromotionCandidate;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who does what in appraisal and promotion. HR (the "manage appraisal and promotion" permission) and the head of
 * Human Capital Management open and close the year's appraisal, change reporting officers and settle disagreements,
 * and run the promotion exercise; the EC approves promotions and reads every appraisal. Each officer fills in their
 * own self-assessment and sees the scores once the reporting and countersigning officers are done. Heads over an
 * officer read their appraisal; only the officers named on it act on it.
 */
final class AppraisalAccess
{
    public static function isManager(User $user): bool
    {
        return $user->can(Roles::MANAGE_APPRAISAL) || HrAccess::department()?->head_user_id === $user->id;
    }

    /** @return Collection<int, User> */
    public static function managers(): Collection
    {
        $ids = User::active()->permission(Roles::MANAGE_APPRAISAL)->pluck('id')->merge(array_filter([HrAccess::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->get();
    }

    /** Reads every appraisal, the promotion exercises and the reports. */
    public static function seesAll(User $user): bool
    {
        return self::isManager($user) || $user->isEc();
    }

    public static function scope(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $query->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('reporting_officer_id', $user->id)->orWhere('countersigning_officer_id', $user->id)
            ->orWhere(fn ($o) => $o->where('user_id', '!=', $user->id)->where(fn ($u) => $u->whereIn('directorate_id', $dirs ?: [0])->orWhereIn('department_id', $units ?: [0]))));
    }

    /** Forms waiting for this user to act on: their own self-assessment or signature, a report, a countersignature, or (HR) a disagreement. */
    public static function waitingFor(User $user): Builder
    {
        $manager = self::isManager($user);

        return Appraisal::query()->whereHas('cycle', fn ($c) => $c->where('status', 'open'))->where(fn ($q) => $q
            ->where(fn ($o) => $o->where('user_id', $user->id)->whereIn('status', [AppraisalStatus::SelfAssessment->value, AppraisalStatus::Acknowledging->value]))
            ->orWhere(fn ($o) => $o->where('status', AppraisalStatus::Reporting->value)->where('reporting_officer_id', $user->id)->where('user_id', '!=', $user->id))
            ->orWhere(fn ($o) => $o->where('status', AppraisalStatus::Countersigning->value)->where('countersigning_officer_id', $user->id)->where('user_id', '!=', $user->id))
            ->when($manager, fn ($m) => $m->orWhere(fn ($o) => $o->where('status', AppraisalStatus::Disputed->value)->where('user_id', '!=', $user->id))));
    }

    public static function canSee(User $user, Appraisal $a): bool
    {
        return self::seesAll($user) || in_array($user->id, array_filter([$a->user_id, $a->reporting_officer_id, $a->countersigning_officer_id]), true)
            || ($a->staff && HrAccess::isOver($user, $a->staff));
    }

    /** The officer sees the scores and comments only once the reporting (and countersigning) officer is done. */
    public static function seesAssessment(User $user, Appraisal $a): bool
    {
        return $a->user_id !== $user->id || $a->status->isReported();
    }

    public static function canFill(User $user, Appraisal $a): bool
    {
        return $a->status === AppraisalStatus::SelfAssessment && $a->user_id === $user->id && $a->cycle->isOpen();
    }

    public static function canReport(User $user, Appraisal $a): bool
    {
        return $a->status === AppraisalStatus::Reporting && $a->reporting_officer_id === $user->id && $a->user_id !== $user->id;
    }

    public static function canCountersign(User $user, Appraisal $a): bool
    {
        return $a->status === AppraisalStatus::Countersigning && $a->countersigning_officer_id === $user->id && $a->user_id !== $user->id;
    }

    public static function canAcknowledge(User $user, Appraisal $a): bool
    {
        return $a->status === AppraisalStatus::Acknowledging && $a->user_id === $user->id;
    }

    public static function canSettle(User $user, Appraisal $a): bool
    {
        return $a->status === AppraisalStatus::Disputed && $a->user_id !== $user->id && self::isManager($user);
    }

    public static function canReassign(User $user, Appraisal $a): bool
    {
        return in_array($a->status, [AppraisalStatus::SelfAssessment, AppraisalStatus::Reporting, AppraisalStatus::Countersigning], true)
            && $a->user_id !== $user->id && self::isManager($user);
    }

    public static function canCancel(User $user, Appraisal $a): bool
    {
        return $a->status->isOpen() && $a->user_id !== $user->id && self::isManager($user);
    }

    /** People who may report on or countersign an appraisal: Head of Unit rank and above, in service. */
    public static function canAppraise(User $user): bool
    {
        return $user->is_active && $user->rank && $user->rank->level() <= Rank::HeadOfDepartment->level();
    }

    // Promotion

    public static function seesPromotions(User $user): bool
    {
        return self::seesAll($user);
    }

    public static function canSeeLetter(User $user, PromotionCandidate $c): bool
    {
        return $c->status === PromotionCandidateStatus::Promoted && ($c->user_id === $user->id || self::seesAll($user)
            || ($c->staff instanceof StaffRecord && HrAccess::isOver($user, $c->staff)));
    }
}
