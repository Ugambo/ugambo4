<?php

namespace App\Support;

use App\Models\Directorate;
use App\Models\User;

/**
 * Whose budget a person sees: all of it for Finance & Accounts, auditors and the
 * EC; for an ED, the departments they supervise; for a Director, their own.
 * Payment vouchers themselves stay under the document rules.
 */
final class FinanceAccess
{
    /** @return int[]|null department ids; null = everything, agency-wide lines included */
    public static function directorateIds(User $user): ?array
    {
        if ($user->isEc() || $user->can(Roles::MANAGE_FINANCE) || $user->can(Roles::VIEW_FINANCE)) {
            return null;
        }

        return Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->all();
    }

    public static function hasAny(User $user): bool
    {
        $ids = self::directorateIds($user);

        return $ids === null || $ids !== [];
    }
}
