<?php

namespace Database\Seeders;

use App\Models\TravelRate;
use Illuminate\Database\Seeder;

/**
 * Sample duty-tour allowance bands, per night (Finance changes them on the Travel rates page to the
 * rates in force). Seeded only when there are no bands yet, so the rates Finance set are kept.
 */
class TravelRateSeeder extends Seeder
{
    public function run(): void
    {
        if (TravelRate::exists()) {
            return;
        }
        foreach ([
            ['label' => 'Junior staff', 'gl_from' => 1, 'gl_to' => 6, 'within_state' => 8000, 'outside_state' => 15000, 'abroad' => 120000],
            ['label' => 'Senior staff', 'gl_from' => 7, 'gl_to' => 12, 'within_state' => 12000, 'outside_state' => 25000, 'abroad' => 180000],
            ['label' => 'Management', 'gl_from' => 13, 'gl_to' => 15, 'within_state' => 18000, 'outside_state' => 35000, 'abroad' => 250000],
            ['label' => 'Directors and above', 'gl_from' => 16, 'gl_to' => 17, 'within_state' => 25000, 'outside_state' => 50000, 'abroad' => 350000],
        ] as $band) {
            TravelRate::create($band);
        }
    }
}
