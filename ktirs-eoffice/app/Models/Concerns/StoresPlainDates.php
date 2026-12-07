<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Stores the date columns listed in $plainDates as YYYY-MM-DD (no time), so that
 * grouping and comparing by day work the same on SQLite and MySQL.
 */
trait StoresPlainDates
{
    public function setAttribute($key, $value)
    {
        parent::setAttribute($key, $value);
        if (in_array($key, $this->plainDates, true) && $value !== null && $value !== '') {
            $this->attributes[$key] = Carbon::parse($value)->toDateString();
        }

        return $this;
    }
}
