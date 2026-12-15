<?php

namespace App\Support;

use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Payments into the State account. Revenue Accounting officers (the "manage revenue" permission) record
 * them and prepare the monthly schedule; the Director of Revenue Accounting certifies it (the EC if there
 * is no Director). The EC, the ED over the department and those who read all revenue (auditors) see it.
 */
final class RemittanceAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.revenue_accounting_department', 'RAD'))->first();
    }

    public static function director(): ?User
    {
        $id = self::department()?->head_user_id;

        return $id ? User::active()->find($id) : null;
    }

    public static function isOfficer(User $user): bool
    {
        return $user->canManageRevenue() || self::director()?->is($user);
    }

    /** Certifies the month's schedule: the Director of Revenue Accounting, or the EC if there is none. */
    public static function certifier(): ?User
    {
        return self::director() ?? User::active()->where('rank', Rank::ExecutiveChairman->value)->first();
    }

    public static function canCertify(User $user): bool
    {
        return self::certifier()?->is($user) ?? false;
    }

    public static function seesAll(User $user): bool
    {
        return RevenueAccess::centreIds($user) === null || self::isOfficer($user)
            || (($d = self::department()) && $d->supervising_ed_id === $user->id);
    }

    /** Officers to tell and remind, the Director included. @return Collection<int, User> */
    public static function officers(): Collection
    {
        return User::active()->permission(Roles::MANAGE_REVENUE)->get()
            ->merge(collect([self::director()])->filter())->reject(fn (User $u) => $u->isEc())->unique('id')->values();
    }
}
