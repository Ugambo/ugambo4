<?php

namespace App\Support;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\IctAsset;
use App\Models\IctTicket;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who works on ICT. Any member of staff raises help desk requests and sees their own, and the
 * equipment issued to them. ICT officers (the "do" permission) work the help desk, keep the asset
 * register and the licences. Managers (the EC, the Director of ICT, the manager role) also assign
 * requests to technicians and propose disposing of equipment, which the EC (or, as set, the ED over
 * ICT or the Director of ICT) approves before it is carried out. The ED over ICT and anyone with the view
 * permission (auditors) read everything. Heads of department and of units read the requests and
 * the equipment of their department or unit (desks included).
 */
final class IctAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.ict_department', 'ICTD'))->first();
    }

    public static function isManager(User $user): bool
    {
        return $user->isEc() || $user->can(Roles::MANAGE_ICT) || (($d = self::department()) && $d->head_user_id === $user->id);
    }

    /** Works the help desk and the register. */
    public static function isOfficer(User $user): bool
    {
        return self::isManager($user) || $user->can(Roles::DO_ICT);
    }

    public static function seesAll(User $user): bool
    {
        return self::isOfficer($user) || $user->can(Roles::VIEW_ICT) || (($d = self::department()) && $d->supervising_ed_id === $user->id);
    }

    /** Departments $user heads. @return int[] */
    public static function headedDirectorateIds(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->pluck('id')->all();
    }

    /** Units $user heads, with their desks. @return int[] */
    public static function headedUnitIds(User $user): array
    {
        $units = Department::where('head_user_id', $user->id)->pluck('id');

        return $units->isEmpty() ? [] : $units->merge(Department::whereIn('parent_id', $units)->pluck('id'))->unique()->values()->all();
    }

    /** Reads the asset register and requests beyond their own: everything, or their department or unit. */
    public static function seesRegister(User $user): bool
    {
        return self::seesAll($user) || self::headedDirectorateIds($user) !== [] || self::headedUnitIds($user) !== [];
    }

    private static function scopeByUnit(Builder $query, User $user, callable $own): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $dirs = self::headedDirectorateIds($user);
        $units = self::headedUnitIds($user);

        return $query->where(function ($q) use ($dirs, $units, $own) {
            $own($q);
            if ($dirs) {
                $q->orWhereIn('directorate_id', $dirs);
            }
            if ($units) {
                $q->orWhereIn('department_id', $units);
            }
        });
    }

    /** Requests $user may read: their own, those they handle, their department's or unit's, or all. */
    public static function scopeTickets(Builder $query, User $user): Builder
    {
        return self::scopeByUnit($query, $user, fn ($q) => $q->where('requester_id', $user->id)->orWhere('assigned_to', $user->id)->orWhere('created_by', $user->id));
    }

    public static function canSeeTicket(User $user, IctTicket $ticket): bool
    {
        return self::seesAll($user) || in_array($user->id, [$ticket->requester_id, $ticket->assigned_to, $ticket->created_by], true)
            || in_array($ticket->directorate_id, self::headedDirectorateIds($user), true) || in_array($ticket->department_id, self::headedUnitIds($user), true);
    }

    public static function scopeAssets(Builder $query, User $user): Builder
    {
        return self::scopeByUnit($query, $user, fn ($q) => $q->where('assigned_to', $user->id));
    }

    public static function canSeeAsset(User $user, IctAsset $asset): bool
    {
        return self::seesAll($user) || $asset->assigned_to === $user->id
            || in_array($asset->directorate_id, self::headedDirectorateIds($user), true) || in_array($asset->department_id, self::headedUnitIds($user), true);
    }

    /**
     * Who approves disposing of equipment, as set by the admin: the Executive Chairman (the default),
     * the ED over ICT, or the Director of ICT.
     */
    public static function disposalApprover(): ?User
    {
        $d = self::department();
        $id = match (Setting::get('ict_disposal_approver', 'ec')) {
            'ed' => $d?->supervising_ed_id,
            'director' => $d?->head_user_id,
            default => null,
        };
        $approver = $id ? User::active()->find($id) : null;

        return $approver ?? User::active()->where('rank', Rank::ExecutiveChairman->value)->first();
    }

    public static function approvesDisposal(User $user): bool
    {
        return self::disposalApprover()?->is($user) ?? false;
    }

    /** ICT staff who take requests: officers and managers (not the EC). @return Collection<int, User> */
    public static function team(): Collection
    {
        $head = self::department()?->head_user_id;

        return User::active()->permission([Roles::DO_ICT, Roles::MANAGE_ICT])->get()
            ->merge(User::active()->whereKey($head ?? 0)->get())->reject(fn (User $u) => $u->isEc())->unique('id')->sortBy('name')->values();
    }

    /** Managers to tell of new requests and what is overdue (not the EC). @return Collection<int, User> */
    public static function managers(): Collection
    {
        $head = self::department()?->head_user_id;

        return User::active()->permission(Roles::MANAGE_ICT)->get()
            ->merge(User::active()->whereKey($head ?? 0)->get())->reject(fn (User $u) => $u->isEc())->unique('id')->values();
    }
}
