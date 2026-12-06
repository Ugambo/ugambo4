<?php

namespace App\Support;

use App\Models\User;

/** Options for the <x-picker> people chooser. */
final class UserOptions
{
    public static function from(iterable $users): array
    {
        return collect($users)->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'detail' => trim(($u->designation ?: $u->rank->label()).($u->directorate ? ' · '.$u->directorate->abbreviation : '')
                .($u->pa_to_id && $u->paTo && ! str_contains((string) $u->designation, 'P.A.') ? ' · P.A. to '.$u->paTo->name : '')),
        ])->values()->all();
    }

    public static function active(?int $except = null): array
    {
        return self::from(User::active()->when($except, fn ($q) => $q->whereKeyNot($except))->with('directorate')->orderBy('name')->get());
    }
}
