<?php

namespace Database\Seeders;

use App\Models\TravelDayBand;
use App\Models\TravelRate;
use App\Models\TravelReason;
use Illuminate\Database\Seeder;

/**
 * Sample duty-tour allowance bands, per night, and the day trip rules (Finance changes them on the Travel rates page to the
 * rates in force). Seeded only when there are no bands yet, so the rates Finance set are kept.
 */
class TravelRateSeeder extends Seeder
{
    public function run(): void
    {
        $this->dayTrips();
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

    /** Sample day trip rules (share of the night rate by kilometres there and back; reasons), kept if already set. */
    private function dayTrips(): void
    {
        if (! TravelDayBand::exists()) {
            foreach ([[0, 49, 0], [50, 149, 25], [150, 299, 50], [300, null, 75]] as [$from, $to, $share]) {
                TravelDayBand::create(['km_from' => $from, 'km_to' => $to, 'share' => $share]);
            }
        }
        if (! TravelReason::exists()) {
            foreach ([
                'Meeting or official assignment' => 100, 'Field work, monitoring or enforcement' => 100, 'Court appearance' => 100,
                'Training or workshop' => 50, 'Delivering or collecting documents or items' => 50,
            ] as $name => $share) {
                TravelReason::create(['name' => $name, 'day_share' => $share]);
            }
        }
    }
}
