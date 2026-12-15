<?php

namespace App\Support;

use App\Models\Directorate;
use App\Models\NtrReturn;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Non-Tax Revenue (NTRD, under the ED Revenue Operations). Its Director and the NTR officers (the "do" permission)
 * keep the register of MDAs that collect fees for the State, record and check their returns, and follow them up.
 * The EC, the ED over the department and those with the "view" permission (Revenue Accounting, Internal Audit)
 * read everything.
 */
final class NtrAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.ntr_department', 'NTRD'))->first();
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
        return self::isHead($user) || $user->can(Roles::DO_NTR);
    }

    public static function seesAll(User $user): bool
    {
        $d = self::department();

        return self::isOfficer($user) || $user->isEc() || $user->can(Roles::VIEW_NTR)
            || ($d !== null && $d->supervising_ed_id !== null && $d->supervising_ed_id === $user->id);
    }

    /** @return Collection<int, User> the Director and the NTR officers */
    public static function officers(): Collection
    {
        $ids = User::active()->permission(Roles::DO_NTR)->pluck('id')->merge(array_filter([self::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->orderBy('name')->get();
    }

    /**
     * A return is accepted by an officer other than the one who recorded it, or by the Director. A queried return is
     * corrected first.
     */
    public static function canAccept(User $user, NtrReturn $return): bool
    {
        return self::isOfficer($user) && ($return->recorded_by !== $user->id || self::isHead($user));
    }

    public static function returnDueDay(): int
    {
        return max(1, min(28, (int) Setting::get('ntr_return_due_day', 15)));
    }

    /** The due day as written, e.g. "15th". */
    public static function dueDayLabel(): string
    {
        $d = self::returnDueDay();

        return $d.(in_array($d % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$d % 10] ?? 'th'));
    }
}
