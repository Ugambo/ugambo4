<?php

namespace App\Policies;

use App\Enums\CircularAudience;
use App\Models\Circular;
use App\Models\User;
use App\Support\Roles;

/**
 * Circulars: the EC, EDs, Directors and HR issue them (their P.A.s and
 * delegates may draft for them; only the issuer publishes, with their PIN).
 * Recipients read them; the issuer's office and auditors follow who has read.
 */
class CircularPolicy
{
    public function create(User $user): bool
    {
        return $user->circularIssuers()->isNotEmpty();
    }

    public function view(User $user, Circular $circular): bool
    {
        if ($this->isOfIssuer($user, $circular)) {
            return true;
        }
        if ($circular->isDraft()) {
            return false;
        }

        return $user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS)
            || $circular->reads()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, Circular $circular): bool
    {
        return $circular->isDraft() && $this->isOfIssuer($user, $circular);
    }

    /** Publishing signs it, so only the issuer does it. */
    public function publish(User $user, Circular $circular): bool
    {
        return $circular->isDraft() && $circular->issued_by === $user->id && $user->canIssueCirculars();
    }

    /** Who has read and acknowledged it. */
    public function track(User $user, Circular $circular): bool
    {
        return ! $circular->isDraft() && ($this->isOfIssuer($user, $circular) || $user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS));
    }

    public function remind(User $user, Circular $circular): bool
    {
        return $circular->isPublished() && $this->isOfIssuer($user, $circular);
    }

    public function withdraw(User $user, Circular $circular): bool
    {
        return $circular->isPublished() && ($circular->issued_by === $user->id || $user->isEc());
    }

    /**
     * The audiences the issuer may address: the EC, EDs and HR anyone; a
     * Director their own directorate or chosen people.
     */
    public static function allows(User $issuer, CircularAudience $audience, array $directorateIds): bool
    {
        if ($issuer->isExecutive() || $issuer->isHr()) {
            return true;
        }

        return match ($audience) {
            CircularAudience::All => false,
            CircularAudience::Directorates => $issuer->directorate_id !== null && array_values(array_unique(array_map('intval', $directorateIds))) === [$issuer->directorate_id],
            CircularAudience::Users => true,
        };
    }

    /** The issuer, whoever wrote it, and the issuer's P.A.s. */
    private function isOfIssuer(User $user, Circular $circular): bool
    {
        return $circular->issued_by === $user->id || $circular->created_by === $user->id
            || ($user->pa_to_id !== null && $user->pa_to_id === $circular->issued_by);
    }
}
