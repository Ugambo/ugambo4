<?php

namespace App\Support;

use App\Enums\NominationStatus;
use App\Models\StaffRecord;
use App\Models\TrainingNomination;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who does what in training. HR (the "manage training" permission) and the head of Human Capital Management
 * keep the plan and its programmes, approve nominations, record attendance and accept reports back; the EC
 * approves the year's plan. Everyone sees the approved programmes and asks to attend; their head recommends.
 * Heads nominate their own staff and see their units' nominations; the person reports back on their own.
 */
final class TrainingAccess
{
    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_TRAINING) || HrAccess::department()?->head_user_id === $user->id;
    }

    /** @return Collection<int, User> */
    public static function managers(): Collection
    {
        $ids = User::active()->permission(Roles::MANAGE_TRAINING)->pluck('id')->merge(array_filter([HrAccess::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->get();
    }

    /** Reads every nomination and the training reports. */
    public static function seesAll(User $user): bool
    {
        return self::isManager($user) || $user->isExecutive() || $user->can(Roles::VIEW_STAFF);
    }

    public static function canNominate(User $user, StaffRecord $staff): bool
    {
        return $staff->status?->allowsLogin() && (self::isManager($user) || HrAccess::isOver($user, $staff));
    }

    public static function scopeNominations(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $query->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('recommender_id', $user->id)->orWhere('requested_by', $user->id)
            ->orWhereHas('staff', fn ($s) => $s->whereIn('directorate_id', $dirs ?: [0])->orWhereIn('department_id', $units ?: [0])));
    }

    public static function canSeeNomination(User $user, TrainingNomination $n): bool
    {
        return self::seesAll($user) || in_array($user->id, array_filter([$n->user_id, $n->recommender_id, $n->requested_by]), true)
            || ($n->staff && HrAccess::isOver($user, $n->staff));
    }

    public static function canRecommend(User $user, TrainingNomination $n): bool
    {
        return $n->status === NominationStatus::Requested && $n->user_id !== $user->id
            && ($n->recommender_id === $user->id || ($n->staff && HrAccess::isOver($user, $n->staff)));
    }

    public static function canDecide(User $user, TrainingNomination $n): bool
    {
        return in_array($n->status, [NominationStatus::Requested, NominationStatus::Nominated], true) && $n->user_id !== $user->id && self::isManager($user);
    }

    public static function canWithdraw(User $user, TrainingNomination $n): bool
    {
        return in_array($n->status, [NominationStatus::Requested, NominationStatus::Nominated, NominationStatus::Approved], true)
            && ! $n->programme->hasStarted()
            && ($n->user_id === $user->id || $n->requested_by === $user->id || self::isManager($user));
    }

    public static function canReport(User $user, TrainingNomination $n): bool
    {
        return $n->status === NominationStatus::Attended && ($n->user_id === $user->id || self::isManager($user));
    }

    public static function canAcceptReport(User $user, TrainingNomination $n): bool
    {
        return $n->status === NominationStatus::Reported && $n->user_id !== $user->id && self::isManager($user);
    }
}
