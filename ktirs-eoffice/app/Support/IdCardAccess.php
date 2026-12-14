<?php

namespace App\Support;

use App\Models\IdCard;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Staff ID cards. Officers ask for their own card; HR (the "manage id cards" permission) and the head of Human
 * Capital Management approve, print and hand over cards, and record cards returned, lost or withdrawn. Heads over
 * an officer can see their card. Anyone can check a card by its QR code (or must sign in first, when the
 * verification page is set to sign-in only).
 */
final class IdCardAccess
{
    public static function isManager(User $user): bool
    {
        return $user->can(Roles::MANAGE_ID_CARDS) || HrAccess::department()?->head_user_id === $user->id;
    }

    /** @return Collection<int, User> */
    public static function managers(): Collection
    {
        $ids = User::active()->permission(Roles::MANAGE_ID_CARDS)->pluck('id')->merge(array_filter([HrAccess::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->get();
    }

    public static function seesRegister(User $user): bool
    {
        return self::isManager($user) || $user->isEc() || $user->can(Roles::VIEW_STAFF);
    }

    public static function scope(Builder $query, User $user): Builder
    {
        if (self::seesRegister($user)) {
            return $query;
        }
        $dirs = HrAccess::directorateIds($user);
        $units = HrAccess::unitIds($user);

        return $query->where(fn ($q) => $q->where('user_id', $user->id)
            ->orWhereHas('staff', fn ($s) => $s->whereIn('directorate_id', $dirs ?: [0])->orWhereIn('department_id', $units ?: [0])));
    }

    public static function canSee(User $user, IdCard $card): bool
    {
        return self::seesRegister($user) || $card->user_id === $user->id || ($card->staff && HrAccess::isOver($user, $card->staff));
    }
}
