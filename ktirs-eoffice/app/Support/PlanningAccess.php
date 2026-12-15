<?php

namespace App\Support;

use App\Enums\DataRequestStatus;
use App\Enums\Rank;
use App\Models\DataRequest;
use App\Models\Directorate;
use App\Models\PlanActivity;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Planning, Research & Statistics (PRSD, under the ED Digital & Statistics). Its Director and the planning officers
 * prepare the annual plan, which the Executive Chairman approves, and follow its progress; the head of each unit
 * reports each quarter on the unit's own activities. Any member of staff can ask for data; a body outside the
 * Service asks by letter, which PRS logs, and data goes out only once approved.
 *
 * The EC, the EDs and PRS see the whole plan and the figures page; Directors see their own units' activities.
 */
final class PlanningAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.planning_department', 'PRSD'))->first();
    }

    public static function head(): ?User
    {
        $id = self::department()?->head_user_id;

        return $id ? User::active()->find($id) : null;
    }

    public static function isHead(User $user): bool
    {
        $d = self::department();

        return $d !== null && $d->head_user_id === $user->id;
    }

    public static function isOfficer(User $user): bool
    {
        return self::isHead($user) || $user->can(Roles::DO_PLANNING);
    }

    /** The whole plan and the data requests log. */
    public static function seesAll(User $user): bool
    {
        return self::isOfficer($user) || $user->isEc() || $user->rank === Rank::ExecutiveDirector || $user->can(Roles::VIEW_PLANNING);
    }

    /** The figures page for the Executive Chairman. */
    public static function seesFigures(User $user): bool
    {
        return self::isOfficer($user) || $user->isEc() || $user->rank === Rank::ExecutiveDirector;
    }

    /** Sees the plan at all: everyone who sees it all, and the heads of units with activities. */
    public static function seesPlan(User $user): bool
    {
        return self::seesAll($user) || HrAccess::directorateIds($user) !== [];
    }

    /** @return Collection<int, User> the Director and the planning officers */
    public static function officers(): Collection
    {
        $ids = User::active()->permission(Roles::DO_PLANNING)->pluck('id')->merge(array_filter([self::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->orderBy('name')->get();
    }

    /** The head of the activity's unit (or the ED over it) reports on it; PRS can record a report for them. */
    public static function canUpdate(User $user, PlanActivity $activity): bool
    {
        return $activity->plan->isApproved() && ! $activity->isClosed()
            && (self::isOfficer($user) || in_array((int) $activity->directorate_id, HrAccess::directorateIds($user), true));
    }

    /** Who approves releasing data outside the Service, for a request prepared by $preparer. */
    public static function releaseApproverFor(?User $preparer): ?User
    {
        $head = self::head();
        if (Setting::get('data_release_approver', 'head') === 'head' && $head && $head->id !== $preparer?->id) {
            return $head;
        }

        return HrAccess::chairman();
    }

    public static function canApprove(User $user, DataRequest $request): bool
    {
        return $request->status === DataRequestStatus::AwaitingApproval && $request->approver_id === $user->id;
    }

    public static function scopeRequests(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $units = HrAccess::directorateIds($user);

        return $query->where(fn ($q) => $q->where('requested_by', $user->id)->orWhere('approver_id', $user->id)
            ->orWhere(fn ($w) => $w->where('source', 'internal')->whereIn('directorate_id', $units ?: [0])));
    }

    public static function canSeeRequest(User $user, DataRequest $request): bool
    {
        return self::seesAll($user) || $request->requested_by === $user->id || $request->approver_id === $user->id
            || (! $request->isExternal() && $request->directorate_id && in_array((int) $request->directorate_id, HrAccess::directorateIds($user), true));
    }
}
