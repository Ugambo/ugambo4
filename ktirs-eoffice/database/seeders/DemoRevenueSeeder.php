<?php

namespace Database\Seeders;

use App\Enums\ReturnStatus;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\RevenueTarget;
use App\Models\TaxHead;
use App\Models\User;
use App\Services\Revenue\ReturnService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample revenue for the DEMO users: targets for this year for every office
 * and tax head, and monthly collection returns from January to last month.
 * Earlier months are accepted; the month before last has late and missing
 * returns; last month is mixed: Funtua's goes through the real workflow
 * (prepared by DEMO-0041, submitted by DEMO-0040, waiting for DEMO-0010 to
 * verify), others are verified, queried, accepted or not started. All figures
 * are fictitious and repeatable.
 */
class DemoRevenueSeeder extends Seeder
{
    /** Share of an office's annual target under each tax head. */
    private const MIX = [
        'area' => ['PAYE' => .25, 'DA' => .20, 'WHT' => .05, 'SD' => .03, 'DL' => .12, 'BPL' => .15, 'RT' => .12, 'NTR' => .08],
        'PITD' => ['PAYE' => .70, 'DA' => .10, 'WHT' => .12, 'CGT' => .03, 'SD' => .05],
        'NTRD' => ['NTR' => .70, 'BPL' => .20, 'DL' => .10],
        'RTD' => ['RT' => 1.0],
    ];

    /** Annual targets at headquarters, in naira. */
    private const HQ_ANNUAL = ['PITD' => 9_000_000_000, 'NTRD' => 1_200_000_000, 'RTD' => 2_400_000_000];

    public function run(ReturnService $service): void
    {
        if (RevenueReturn::exists() || RevenueTarget::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $accountant = User::where('staff_id', 'DEMO-0036')->first();
        $officer = User::where('staff_id', 'DEMO-0041')->first();
        $controller = User::where('staff_id', 'DEMO-0040')->first();
        $director = User::where('staff_id', 'DEMO-0010')->first();
        if (! $accountant || ! $officer || ! $controller || ! $director) {
            return;
        }

        $heads = TaxHead::pluck('id', 'code');
        $centres = RevenueCentre::active()->with('unit.head', 'directorate.head')->ordered()->get();
        $now = CarbonImmutable::now();
        $year = $now->year;
        $last = $now->subMonthNoOverflow();
        $lastMonth = $last->year === $year ? $last->month : 0;

        DB::transaction(function () use ($centres, $heads, $year, $lastMonth, $accountant) {
            foreach ($centres as $c) {
                $mix = self::MIX[$c->code] ?? self::MIX['area'];
                $annual = self::HQ_ANNUAL[$c->code] ?? (40_000_000 + (crc32($c->code) % 160) * 1_000_000);
                foreach ($mix as $code => $share) {
                    $monthly = round($annual * $share / 12, -3);
                    foreach (range(1, 12) as $m) {
                        RevenueTarget::create(['revenue_centre_id' => $c->id, 'tax_head_id' => $heads[$code], 'year' => $year, 'month' => $m, 'amount' => $monthly, 'set_by' => $accountant->id]);
                    }
                }
            }

            // Accepted returns up to the month before last; a few of the latest came in late, one is still missing
            foreach (range(1, max(0, $lastMonth - 1)) as $m) {
                foreach ($centres as $i => $c) {
                    $isPrevious = $m === $lastMonth - 1;
                    if ($isPrevious && $i === 5) {
                        continue; // never sent: shows as late
                    }
                    $daysLate = $isPrevious && in_array($i, [2, 9], true) ? 4 + $i : 0;
                    $this->historical($c, $year, $m, $heads, $accountant, ReturnStatus::Accepted, $daysLate);
                }
            }
        });

        if ($lastMonth < 1) {
            return;
        }
        // Last month. Funtua: through the workflow, waiting for the Director of Field Operations
        $funtua = $centres->first(fn ($c) => $c->code === 'ARO-FUN');
        foreach ($centres as $i => $c) {
            if ($funtua && $c->is($funtua)) {
                $return = $service->open($c, $year, $lastMonth, $officer);
                $lines = [];
                foreach (self::MIX['area'] as $code => $share) {
                    $amount = $this->amount($c, $year, $lastMonth, $code, $share);
                    $lines[$heads[$code]] = ['collected' => $amount, 'banked' => $amount, 'receipts' => 20 + crc32($code) % 180];
                }
                $service->save($return, $lines, 'All collections banked with the designated banks. Bank statements attached at the office.', $officer);
                $service->submit($return->fresh('centre'), $controller);

                continue;
            }
            $status = match (true) {
                $i % 5 === 1 => ReturnStatus::Verified,     // waiting for Revenue Accounting
                $i % 5 === 3 => ReturnStatus::Queried,      // back with the office
                $i % 5 === 4 => null,                       // not started yet
                default => ReturnStatus::Accepted,
            };
            if ($status) {
                $r = $this->historical($c, $year, $lastMonth, $heads, $accountant, $status, 0);
                if ($status === ReturnStatus::Queried) {
                    $r->forceFill(['query_note' => 'The Development Levy figure does not agree with the bank statement. Please check and resubmit.', 'queried_at' => $r->submitted_at->addDay()])->save();
                    $r->steps()->create(['action' => 'queried', 'user_id' => $accountant->id, 'note' => $r->query_note])->forceFill(['created_at' => $r->queried_at])->save();
                }
            }
        }
    }

    /** A return as if sent on time (or $daysLate after the due date) and taken as far as $status. */
    private function historical(RevenueCentre $c, int $year, int $month, $heads, User $accountant, ReturnStatus $status, int $daysLate): RevenueReturn
    {
        $due = RevenueReturn::dueDate($year, $month);
        $sent = $daysLate ? $due->startOfDay()->addDays($daysLate)->setTime(11, 20) : $due->startOfDay()->subDays(1 + crc32($c->code.$month) % 6)->setTime(10, 5);
        // Last month's returns are still coming in: none sent later than a few days ago, so every step is in the past
        $latest = CarbonImmutable::now()->subDays(3 + crc32($c->code) % 3)->setTime(9 + crc32($c->code) % 6, 10);
        $sent = $sent->min($latest);
        $submitter = $c->submitter();
        $verifier = $c->verifier();
        $return = RevenueReturn::create([
            'reference' => RevenueReturn::referenceFor($c, $year, $month), 'revenue_centre_id' => $c->id, 'year' => $year, 'month' => $month,
            'status' => $status, 'prepared_by' => $submitter?->id,
        ]);
        foreach (self::MIX[$c->code] ?? self::MIX['area'] as $code => $share) {
            $amount = $this->amount($c, $year, $month, $code, $share);
            $return->lines()->create(['tax_head_id' => $heads[$code], 'collected' => $amount, 'banked' => $amount, 'receipts' => 10 + crc32($c->code.$code.$month) % 300]);
        }
        $verifiedAt = $sent->addDay();
        $acceptedAt = $sent->addDays(2);
        $return->forceFill([
            'total_collected' => $return->lines()->sum('collected'), 'total_banked' => $return->lines()->sum('banked'),
            'submitted_by' => $submitter?->id, 'submitted_at' => $sent,
            'verified_by' => $status === ReturnStatus::Queried ? null : ($verifier ?? $submitter)?->id,
            'verified_at' => $status === ReturnStatus::Queried ? null : $verifiedAt,
            'accepted_by' => $status === ReturnStatus::Accepted ? $accountant->id : null,
            'accepted_at' => $status === ReturnStatus::Accepted ? $acceptedAt : null,
            'created_at' => $sent->subDay(), 'updated_at' => $status === ReturnStatus::Accepted ? $acceptedAt : $sent,
        ])->save();

        $steps = [['prepared', $submitter, $sent->subDay()], ['submitted', $submitter, $sent]];
        if ($status !== ReturnStatus::Queried && $verifier && ! $verifier->is($submitter)) {
            $steps[] = ['verified', $verifier, $verifiedAt];
        }
        if ($status === ReturnStatus::Accepted) {
            $steps[] = ['accepted', $accountant, $acceptedAt];
        }
        foreach ($steps as [$action, $by, $at]) {
            if ($by) {
                $return->steps()->create(['action' => $action, 'user_id' => $by->id])->forceFill(['created_at' => $at])->save();
            }
        }

        return $return;
    }

    /** What an office collected under a head in a month: between 75% and 124% of target, repeatably. */
    private function amount(RevenueCentre $c, int $year, int $month, string $code, float $share): float
    {
        $annual = self::HQ_ANNUAL[$c->code] ?? (40_000_000 + (crc32($c->code) % 160) * 1_000_000);
        $factor = (75 + crc32($c->code.$code.$year.$month) % 50) / 100;

        return round($annual * $share / 12 * $factor, 2);
    }
}
