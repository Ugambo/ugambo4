<?php

namespace App\Policies;

use App\Models\Dispatch;
use App\Models\User;

/**
 * The dispatch register: central Registry runs all of it and each office's
 * P.A.s run their office's part; the EC and auditors read it; requesters
 * follow their own letters.
 */
class DispatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canSeeRegistry();
    }

    public function view(User $user, Dispatch $dispatch): bool
    {
        if ($user->canSeeRegistry() && (! $user->seesOnlyOwnOffice() || $this->ofOffice($user, $dispatch))) {
            return true;
        }

        return $dispatch->requested_by === $user->id
            || $dispatch->created_by === $user->id
            || ($dispatch->document && $user->can('view', $dispatch->document));
    }

    public function create(User $user): bool
    {
        return $user->canLogLetters();
    }

    public function update(User $user, Dispatch $dispatch): bool
    {
        return $user->isRegistry() || $this->ofOffice($user, $dispatch) || ($user->isPa() && $dispatch->created_by === $user->id);
    }

    private function ofOffice(User $user, Dispatch $dispatch): bool
    {
        return $user->isPa() && $dispatch->office_id !== null && $dispatch->office_id === $user->pa_to_id;
    }
}
