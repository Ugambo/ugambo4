<?php

namespace Database\Seeders;

use App\Models\TravelReason;
use App\Models\TravelRequest;
use App\Models\User;
use App\Services\Travel\TravelService;
use App\Support\Attachments;
use App\Support\WorkingDays;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample travel for the DEMO users, around the day the demo is built, at the sample rates:
 *  - waiting for the head of unit to recommend (DEMO-0011, for DEMO-0010), and recommended and waiting
 *    for the ED (DEMO-0014);
 *  - the Director, Field Operations approved and the advance still to pay (Accounts officer DEMO-0037);
 *  - the ED Revenue Operations at the Joint Tax Board in Abuja, approved by the EC, advance paid, in the diary;
 *  - an advance not retired in time (DEMO-0041), a retirement with Finance to check (DEMO-0046) and one
 *    retired and reimbursed (DEMO-0039);
 *  - one not approved and one cancelled.
 * The receipts are sample PDFs.
 */
class DemoTravelSeeder extends Seeder
{
    public function run(TravelService $travel): void
    {
        if (TravelRequest::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $ids = ['DEMO-0001', 'DEMO-0002', 'DEMO-0010', 'DEMO-0011', 'DEMO-0013', 'DEMO-0014', 'DEMO-0017', 'DEMO-0019', 'DEMO-0032', 'DEMO-0033', 'DEMO-0037',
            'DEMO-0038', 'DEMO-0039', 'DEMO-0040', 'DEMO-0041', 'DEMO-0046', 'DEMO-0048', 'DEMO-0049', 'DEMO-0004'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        $ec = $p['DEMO-0001'];
        $accounts = $p['DEMO-0037'];
        $day = fn (int $workingDays) => $workingDays >= 0 ? WorkingDays::add(today(), $workingDays) : self::back($workingDays);
        // The reason by name, and the kilometres there and back by destination
        $reasons = TravelReason::pluck('id', 'name');
        $km = ['Kaduna' => 520, 'Daura and Mai\'adua' => 220, 'Kano' => 340, 'Abuja' => 1000, 'Daura' => 160, 'Lagos' => 2000, 'Funtua' => 320];
        $ask = function (User $by, array $data, ?User $for = null) use ($travel, $reasons, $km) {
            $data['travel_reason_id'] = $reasons[$data['reason'] ?? 'Meeting or official assignment'] ?? null;
            unset($data['reason']);

            return $travel->request($data + ['traveller_id' => ($for ?? $by)->id, 'mode' => 'road', 'distance_km' => $km[$data['destination']] ?? null], $by);
        };

        // Waiting for the head of unit
        $ask($p['DEMO-0011'], ['purpose' => 'Training on the new PAYE schedules and the TMS remittance module, organised by the Joint Tax Board',
            'reason' => 'Training or workshop',
            'destination' => 'Kaduna', 'scope' => 'outside_state', 'departs_on' => $day(6)->toDateString(), 'returns_on' => $day(8)->toDateString(),
            'fare' => 12000, 'other_costs' => 25000, 'other_note' => 'Course registration']);

        // Recommended, waiting for the ED
        $t = $ask($p['DEMO-0014'], ['purpose' => 'Field verification of PAYE returns of three employers with branches in Daura and Mai\'adua',
            'reason' => 'Field work, monitoring or enforcement', 'destination' => 'Daura and Mai\'adua', 'scope' => 'within_state', 'departs_on' => $day(4)->toDateString(), 'returns_on' => $day(5)->toDateString(),
            'mode' => 'official_vehicle', 'other_costs' => 5000, 'other_note' => 'Local transport']);
        $travel->recommend($t, 'Part of the verification plan for the quarter.', $p['DEMO-0013']);
        $this->backdate($t, ['requested' => $day(-1)]);

        // Approved; the advance to pay
        $t = $ask($p['DEMO-0010'], ['purpose' => 'Meeting of Directors of Field Operations of the North-West States on joint enforcement',
            'destination' => 'Kano', 'scope' => 'outside_state', 'departs_on' => $day(2)->toDateString(), 'returns_on' => $day(3)->toDateString(), 'fare' => 8000]);
        $travel->approve($t, null, $p['DEMO-0002']);
        $this->backdate($t, ['requested' => $day(-2), 'approved' => $day(-1)]);

        // The ED at the Joint Tax Board, in the diary (the EC goes too: see the EC's diary)
        $nextWed = today()->next(Carbon::WEDNESDAY);
        if (today()->diffInDays($nextWed) < 5) {
            $nextWed->addWeek();
        }
        $t = $ask($p['DEMO-0033'], ['purpose' => 'Joint Tax Board quarterly meeting, with the Executive Chairman', 'destination' => 'Abuja', 'scope' => 'outside_state',
            'departs_on' => $nextWed->toDateString(), 'returns_on' => $nextWed->copy()->addDays(2)->toDateString(), 'mode' => 'air', 'fare' => 185000], $p['DEMO-0002']);
        $travel->approve($t, 'Approved. Travel with me.', $ec);
        $travel->recordAdvance($t, (float) $t->advance_requested, today()->toDateString(), 'PV/FAD/'.now()->year.'/0412', $accounts);
        $this->backdate($t, ['requested' => $day(-3), 'approved' => $day(-2)]);

        // A day trip: out and back the same day, with the day allowance by kilometres and reason
        $t = $ask($p['DEMO-0041'], ['purpose' => 'Enforcement drive in Funtua market with the Funtua area office team', 'destination' => 'Funtua',
            'reason' => 'Field work, monitoring or enforcement', 'scope' => 'within_state', 'departs_on' => $day(3)->toDateString(),
            'returns_on' => $day(3)->toDateString(), 'mode' => 'official_vehicle']);
        $travel->recommend($t, null, $p['DEMO-0040']);
        $travel->approve($t, null, $p['DEMO-0002']);
        $this->backdate($t, ['requested' => $day(-2), 'recommended' => $day(-2), 'approved' => $day(-1)]);

        // Back and not retired in time
        $t = $ask($p['DEMO-0041'], ['purpose' => 'Enforcement visit to defaulting hotels in Daura with the area office team', 'destination' => 'Daura',
            'reason' => 'Field work, monitoring or enforcement', 'scope' => 'within_state', 'departs_on' => $day(-18)->toDateString(), 'returns_on' => $day(-16)->toDateString(), 'other_costs' => 6000, 'other_note' => 'Local transport']);
        $travel->recommend($t, null, $p['DEMO-0040']);
        $travel->approve($t, null, $p['DEMO-0002']);
        $travel->recordAdvance($t, (float) $t->advance_requested, $day(-19)->toDateString(), 'PV/FAD/'.now()->year.'/0377', $accounts);
        $this->backdate($t, ['requested' => $day(-23), 'recommended' => $day(-22), 'approved' => $day(-21), 'advance' => $day(-19)]);

        // Retired, with Finance to check (a refund due)
        $t = $ask($p['DEMO-0046'], ['purpose' => 'Workshop on the Nigeria Tax Administration Act for State revenue officers', 'destination' => 'Abuja',
            'reason' => 'Training or workshop', 'scope' => 'outside_state', 'departs_on' => $day(-9)->toDateString(), 'returns_on' => $day(-6)->toDateString(), 'fare' => 30000,
            'other_costs' => 15000, 'other_note' => 'Workshop materials']);
        $travel->recommend($t, null, $p['DEMO-0013']);
        $travel->approve($t, null, $p['DEMO-0002']);
        $travel->recordAdvance($t, (float) $t->advance_requested, $day(-10)->toDateString(), 'PV/FAD/'.now()->year.'/0398', $accounts);
        $travel->submitRetirement($t, ['report' => "Attended the three-day workshop with officers from 19 States.\n\nKey points: the new Act's rules on joint audits, "
            ."the timelines for objections, and the move to electronic filing for PAYE. Slides filed in the PITD training file.\n\nCame back a day early: the last session was cancelled.",
            'returned_on' => $day(-7)->toDateString(), 'actual_fare' => 28000, 'actual_other' => 15000], null, $p['DEMO-0046']);
        $this->receipts($t->fresh(), $p['DEMO-0046'], ['Bus ticket Katsina–Abuja and back', 'Workshop materials']);
        $this->backdate($t, ['requested' => $day(-14), 'recommended' => $day(-13), 'approved' => $day(-12), 'advance' => $day(-10), 'submitted' => $day(-5)]);

        // Retired and closed: reimbursed
        $t = $ask($p['DEMO-0039'], ['purpose' => 'Desk review at the head office of a construction company under audit', 'destination' => 'Kano',
            'reason' => 'Field work, monitoring or enforcement', 'scope' => 'outside_state', 'departs_on' => $day(-25)->toDateString(), 'returns_on' => $day(-23)->toDateString(), 'fare' => 8000, 'advance_requested' => 50000]);
        $travel->recommend($t, null, $p['DEMO-0038']);
        $travel->approve($t, null, $p['DEMO-0004']);
        $travel->recordAdvance($t, 50000, $day(-26)->toDateString(), 'PV/FAD/'.now()->year.'/0351', $accounts);
        $travel->submitRetirement($t, ['report' => 'Reviewed the ledgers and payroll for 2023 and 2024 with the company\'s accountants. Findings in the audit file.',
            'returned_on' => $day(-23)->toDateString(), 'actual_fare' => 9500], null, $p['DEMO-0039']);
        $this->receipts($t->fresh(), $p['DEMO-0039'], ['Bus tickets Katsina–Kano and back']);
        $travel->settle($t->fresh(), 'PV/FAD/'.now()->year.'/0388', $day(-18)->toDateString(), null, $accounts);
        $this->backdate($t, ['requested' => $day(-30), 'recommended' => $day(-29), 'approved' => $day(-28), 'advance' => $day(-26), 'submitted' => $day(-21), 'retired' => $day(-18)]);

        // Not approved; cancelled
        $t = $ask($p['DEMO-0049'], ['purpose' => 'Visit to a State revenue service to see its taxpayer service centre', 'destination' => 'Lagos', 'scope' => 'outside_state',
            'departs_on' => $day(10)->toDateString(), 'returns_on' => $day(13)->toDateString(), 'mode' => 'air', 'fare' => 160000]);
        $travel->recommend($t, null, $p['DEMO-0048']);
        $travel->reject($t, 'Not in this quarter\'s training budget. Ask again in the next quarter with the unit\'s plan.', $p['DEMO-0004']);
        $this->backdate($t, ['requested' => $day(-3), 'recommended' => $day(-2), 'rejected' => $day(-1)]);

        $t = $ask($p['DEMO-0017'], ['purpose' => 'Collection of the new official vehicles from the dealer', 'destination' => 'Kaduna', 'scope' => 'outside_state',
            'reason' => 'Delivering or collecting documents or items', 'departs_on' => $day(7)->toDateString(), 'returns_on' => $day(7)->toDateString(), 'other_costs' => 4000]);
        $travel->cancel($t, 'The dealer will deliver the vehicles to Katsina.', $p['DEMO-0017']);
        $this->backdate($t, ['requested' => $day(-2), 'cancelled' => $day(-1)]);
    }

    private static function back(int $workingDays): Carbon
    {
        $d = today();
        for ($i = 0; $i < -$workingDays; $i++) {
            do {
                $d->subDay();
            } while ($d->isWeekend());
        }

        return $d;
    }

    /** Dates each step to the day given (at mid-morning), so the history reads as it would have happened. */
    private function backdate(TravelRequest $t, array $days): void
    {
        $t = $t->fresh();
        $at = fn (Carbon $d, int $i) => $d->copy()->setTime(9 + $i, 15);
        foreach ($t->events()->reorder('id')->get() as $i => $e) {
            if (isset($days[$e->kind])) {
                $e->forceFill(['created_at' => $at($days[$e->kind], $i)])->saveQuietly();
            }
        }
        $fields = ['requested' => 'created_at', 'recommended' => 'recommended_at', 'approved' => 'approved_at', 'submitted' => 'submitted_at', 'retired' => 'retired_at'];
        $t->timestamps = false;
        foreach ($fields as $kind => $col) {
            if (isset($days[$kind]) && ($kind === 'requested' || $t->{$col})) {
                $t->{$col} = $at($days[$kind], array_search($kind, array_keys($fields), true));
            }
        }
        $t->updated_at = $t->created_at->max($t->retired_at ?? $t->submitted_at ?? $t->approved_at ?? $t->created_at);
        $t->saveQuietly();
        $t->attachments()->update(['created_at' => $t->submitted_at ?? $t->created_at]);
    }

    private function receipts(TravelRequest $t, User $by, array $titles): void
    {
        foreach ($titles as $i => $title) {
            $pdf = Pdf::loadHTML('<div style="font-family: DejaVu Sans; padding: 30mm 20mm;"><h2 style="color:#888">Receipt (sample)</h2><p><strong>'.e($title).'</strong></p>'
                .'<p style="color:#666">This is demonstration content for the e-Office. In real use, the traveller scans the receipt here.</p></div>')->setPaper('a5')->output();
            Attachments::storeBytes($pdf, 'receipt-'.($i + 1).'.pdf', 'application/pdf', $t, $by, 'receipt');
        }
    }
}
