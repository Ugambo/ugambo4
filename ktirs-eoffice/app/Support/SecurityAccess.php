<?php

namespace App\Support;

use App\Enums\GatePassStatus;
use App\Models\Directorate;
use App\Models\GatePass;
use App\Models\SecurityIncident;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Security (SEU, in the Executive Chairman's office). Security officers (the "do" permission) and the head of the
 * unit keep the gate log and the keys register, let property out on approved gate passes and look into
 * incidents; the head (or the EC) closes incidents. The EC, internal auditors and anyone with the view
 * permission read everything.
 *
 * Any officer can ask for a gate pass and report an incident. A gate pass is approved by the head of the
 * officer's department; the ED over it when the head asks; the EC for an ED or a unit with nobody above it.
 * Officers see the passes they asked for and the incidents they reported; heads see their department's passes.
 */
final class SecurityAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.security_department', 'SEU'))->first();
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
        return self::isHead($user) || $user->can(Roles::DO_SECURITY);
    }

    /** May close incidents and edit the keys register. */
    public static function isManager(User $user): bool
    {
        return self::isHead($user) || $user->isEc();
    }

    public static function seesAll(User $user): bool
    {
        return self::isOfficer($user) || $user->isEc() || $user->can(Roles::VIEW_SECURITY);
    }

    /** @return Collection<int, User> the head and the security officers */
    public static function officers(): Collection
    {
        $ids = User::active()->permission(Roles::DO_SECURITY)->pluck('id')->merge(array_filter([self::department()?->head_user_id]));

        return User::active()->whereIn('id', $ids->unique()->all())->orderBy('name')->get();
    }

    /** @return string[] */
    public static function gates(): array
    {
        $gates = array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('gate_names', 'Main gate')))));

        return $gates ?: ['Main gate'];
    }

    // Gate passes

    /** Who approves a gate pass asked for by $requester. */
    public static function passApproverFor(User $requester): ?User
    {
        $dir = $requester->directorate;
        foreach ([$dir?->head_user_id, $dir?->supervising_ed_id] as $id) {
            if ($id && $id !== $requester->id && ($u = User::active()->find($id))) {
                return $u;
            }
        }
        $ec = HrAccess::chairman();

        return $ec && $ec->id !== $requester->id ? $ec : null;
    }

    public static function canDecidePass(User $user, GatePass $pass): bool
    {
        return $pass->status === GatePassStatus::Requested && $pass->approver_id === $user->id;
    }

    public static function scopePasses(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }
        $units = HrAccess::directorateIds($user);

        return $query->where(fn ($q) => $q->where('requested_by', $user->id)->orWhere('approver_id', $user->id)->orWhereIn('directorate_id', $units ?: [0]));
    }

    public static function canSeePass(User $user, GatePass $pass): bool
    {
        return self::seesAll($user) || $pass->requested_by === $user->id || $pass->approver_id === $user->id
            || ($pass->directorate_id && in_array((int) $pass->directorate_id, HrAccess::directorateIds($user), true));
    }

    // Incidents

    public static function scopeIncidents(Builder $query, User $user): Builder
    {
        return self::seesAll($user) ? $query : $query->where('reported_by', $user->id);
    }

    public static function canSeeIncident(User $user, SecurityIncident $incident): bool
    {
        return self::seesAll($user) || $incident->reported_by === $user->id;
    }
}
