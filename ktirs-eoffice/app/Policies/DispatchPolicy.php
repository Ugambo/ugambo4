<?php

namespace App\Policies;

use App\Models\Dispatch;
use App\Models\User;

/** The dispatch register: Registry runs it; the EC and auditors read it; requesters follow their own letters. */
class DispatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canSeeRegistry();
    }

    public function view(User $user, Dispatch $dispatch): bool
    {
        return $user->canSeeRegistry()
            || $dispatch->requested_by === $user->id
            || ($dispatch->document && $user->can('view', $dispatch->document));
    }

    public function create(User $user): bool
    {
        return $user->isRegistry();
    }

    public function update(User $user, Dispatch $dispatch): bool
    {
        return $user->isRegistry();
    }
}
