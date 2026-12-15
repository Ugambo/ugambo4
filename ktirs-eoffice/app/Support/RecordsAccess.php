<?php

namespace App\Support;

use App\Models\User;

/**
 * Records management: Registry (file managers) applies the retention rules,
 * archives files and proposes disposals; the Executive Chairman approves
 * destruction; the Super Admin may also set the rules; document auditors
 * may look.
 */
final class RecordsAccess
{
    public static function manages(User $user): bool
    {
        return $user->isFileManager();
    }

    public static function sees(User $user): bool
    {
        return self::manages($user) || $user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS) || $user->can(Roles::MANAGE_SETTINGS);
    }

    public static function setsRules(User $user): bool
    {
        return self::manages($user) || $user->can(Roles::MANAGE_SETTINGS);
    }

    public static function approvesDisposal(User $user): bool
    {
        return $user->isEc();
    }
}
