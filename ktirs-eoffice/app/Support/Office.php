<?php

namespace App\Support;

use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Offices are the Executive Chairman's and each Executive Director's. Each has
 * P.A.s who log and dispatch the office's letters and keep its files. An ED's
 * office covers the directorates that ED supervises; anything else belongs to
 * the EC's office.
 */
final class Office
{
    public static function ec(): ?User
    {
        return User::active()->ofRank(Rank::ExecutiveChairman)->orderBy('id')->first();
    }

    /** The office a person's letters belong to: their own (EC/ED), their principal's (P.A.), or their directorate's ED. */
    public static function principalFor(User $person): ?User
    {
        if ($person->isEc() || $person->isEd()) {
            return $person;
        }
        if ($person->isPa() && $person->paTo) {
            return $person->paTo;
        }

        return self::principalForDirectorate($person->directorate_id);
    }

    public static function principalForDirectorate(?int $directorateId): ?User
    {
        $edId = $directorateId ? Directorate::whereKey($directorateId)->value('supervising_ed_id') : null;
        $ed = $edId ? User::active()->find($edId) : null;

        return $ed ?? self::ec();
    }

    /** @return Collection<int, User> active P.A.s of an office */
    public static function pas(?User $principal): Collection
    {
        return $principal ? User::active()->where('pa_to_id', $principal->id)->get() : collect();
    }

    /** "Office of the Executive Chairman" / "Office of the ED (Operations)". */
    public static function label(?User $principal): string
    {
        if (! $principal) {
            return '—';
        }

        if ($principal->isEc()) {
            return 'Office of the Executive Chairman';
        }

        return $principal->designation ? 'Office of the '.$principal->designation : 'Office of '.$principal->name;
    }
}
