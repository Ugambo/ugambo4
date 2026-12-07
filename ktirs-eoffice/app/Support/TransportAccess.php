<?php

namespace App\Support;

use App\Enums\Rank;
use App\Enums\TripStatus;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\FleetDriver;
use App\Models\TripRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who works on transport. Any member of staff asks for a vehicle and sees their own requests. The
 * head of their unit (or, failing one, of their department) approves; Directors and above need no
 * approval. Transport officers (the "do" permission) allocate vehicles and drivers, close trips, and
 * keep the fleet, fuel and maintenance records. Managers (the EC, the Director of Administration &
 * General Services, the head of the Transport unit, the manager role) also register drivers, ground
 * and dispose of vehicles. The ED over Administration and anyone with the view permission (auditors)
 * read everything. Heads of department and of units read their people's requests; drivers see
 * the trips they are given.
 */
final class TransportAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.transport_department', 'AGSD'))->first();
    }

    public static function unit(): ?Department
    {
        return Department::where('abbreviation', (string) config('eoffice.transport_unit', 'AGSD-TRN'))->first();
    }

    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_TRANSPORT)
            || (($d = self::department()) && $d->head_user_id === $user->id)
            || (($u = self::unit()) && $u->head_user_id === $user->id);
    }

    /** Allocates vehicles and keeps the fleet records. */
    public static function isOfficer(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::DO_TRANSPORT);
    }

    public static function seesAll(User $user): bool
    {
        return self::isOfficer($user) || $user->can(Roles::VIEW_TRANSPORT) || (($d = self::department()) && $d->supervising_ed_id === $user->id);
    }

    public static function isDriver(User $user): bool
    {
        return FleetDriver::where('user_id', $user->id)->where('is_active', true)->exists();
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

    /** Reads requests beyond their own: everything, or their department's or unit's. */
    public static function seesUnitTrips(User $user): bool
    {
        return self::seesAll($user) || self::headedDirectorateIds($user) !== [] || self::headedUnitIds($user) !== [];
    }

    /**
     * Who approves $requester's vehicle requests: the head of their unit (or of the office above
     * a desk), else the head of their department, else the ED over it. Null when no approval is
     * needed: Directors and above, or nobody above them.
     */
    public static function approverFor(User $requester): ?User
    {
        if ($requester->rankLevel() <= Rank::Director->level()) {
            return null;
        }
        $unit = $requester->department;
        $seen = 0;
        while ($unit && $seen++ < 5) {
            if ($unit->head_user_id && $unit->head_user_id !== $requester->id && ($head = User::active()->find($unit->head_user_id))) {
                return $head;
            }
            $unit = $unit->parent_id ? Department::find($unit->parent_id) : null;
        }
        $dept = $requester->directorate;
        foreach ([$dept?->head_user_id, $dept?->supervising_ed_id] as $id) {
            if ($id && $id !== $requester->id && ($head = User::active()->find($id))) {
                return $head;
            }
        }

        return null;
    }

    /** May decide this request: the approver (or someone acting for them), the head of the department, or the EC. */
    public static function canApprove(User $user, TripRequest $trip): bool
    {
        if ($trip->status !== TripStatus::PendingApproval || $trip->requester_id === $user->id) {
            return false;
        }

        return $user->isEc() || $trip->approver_id === $user->id
            || ($trip->approver && $user->canActFor($trip->approver))
            || in_array($trip->directorate_id, self::headedDirectorateIds($user), true);
    }

    /** Requests waiting for $user's decision. */
    public static function awaitingApproval(Builder $query, User $user): Builder
    {
        $dirs = self::headedDirectorateIds($user);
        $principals = $user->currentPrincipals()->pluck('id')->all();

        return $query->where('status', TripStatus::PendingApproval->value)->where('requester_id', '!=', $user->id)
            ->where(fn ($q) => $q->whereIn('approver_id', array_merge([$user->id], $principals))->when($dirs, fn ($w) => $w->orWhereIn('directorate_id', $dirs)));
    }

    /** Requests $user may read: their own, those they approve or drive, their department's or unit's, or all. */
    public static function scopeTrips(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = self::headedDirectorateIds($user);
        $units = self::headedUnitIds($user);

        return $query->where(function ($q) use ($user, $dirs, $units) {
            $q->where('requester_id', $user->id)->orWhere('created_by', $user->id)->orWhere('approver_id', $user->id)
                ->orWhere('decided_by', $user->id)->orWhere('driver_id', $user->id);
            if ($dirs) {
                $q->orWhereIn('directorate_id', $dirs);
            }
            if ($units) {
                $q->orWhereIn('department_id', $units);
            }
        });
    }

    public static function canSeeTrip(User $user, TripRequest $trip): bool
    {
        return self::seesAll($user) || self::canApprove($user, $trip)
            || in_array($user->id, [$trip->requester_id, $trip->created_by, $trip->approver_id, $trip->decided_by, $trip->driver_id], true)
            || in_array($trip->directorate_id, self::headedDirectorateIds($user), true) || in_array($trip->department_id, self::headedUnitIds($user), true);
    }

    /** Transport staff to tell of approved requests and papers to renew (not the EC). @return Collection<int, User> */
    public static function team(): Collection
    {
        $heads = array_filter([self::department()?->head_user_id, self::unit()?->head_user_id]);

        return User::active()->permission([Roles::DO_TRANSPORT, Roles::MANAGE_TRANSPORT])->get()
            ->merge(User::active()->whereKey($heads ?: [0])->get())->reject(fn (User $u) => $u->isEc())->unique('id')->sortBy('name')->values();
    }
}
