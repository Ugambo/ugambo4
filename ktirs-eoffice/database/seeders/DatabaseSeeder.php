<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles, placeholder directorates and the Super Admin are always seeded.
     * Sample (DEMO) users are seeded outside production, or in production
     * only when EOFFICE_SEED_DEMO=true.
     */
    public function run(): void
    {
        // Settings are cached outside the database: after migrate:fresh the cache would still hold the old values
        Cache::forget(Setting::CACHE_KEY);

        $this->call([
            RolesAndPermissionsSeeder::class,
            OrganisationSeeder::class,
            RevenueSeeder::class,
            AdminSeeder::class,
            LeaveTypeSeeder::class,
            TravelRateSeeder::class,
        ]);

        if (! app()->isProduction() || filter_var(env('EOFFICE_SEED_DEMO', false), FILTER_VALIDATE_BOOL)) {
            $this->call(DemoSeeder::class);
        }
    }
}
