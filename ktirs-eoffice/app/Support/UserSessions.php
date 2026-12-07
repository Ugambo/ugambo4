<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Signs a user out of their other browsers (sessions are kept in the database). Used when the password
 * changes or is reset, when the account is deactivated, and when two-step sign-in is reset or moved.
 */
class UserSessions
{
    public static function endOthers(User $user): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }
        $keep = auth()->id() === $user->id && request()->hasSession() ? request()->session()->getId() : null;

        return DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)
            ->when($keep, fn ($q) => $q->where('id', '!=', $keep))->delete();
    }
}
