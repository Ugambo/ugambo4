<?php

namespace Database\Seeders;

use App\Enums\ReturnStatus;
use App\Models\RemittanceSchedule;
use App\Models\RevenueReturnLine;
use App\Models\StateRemittance;
use App\Models\User;
use App\Services\Revenue\RemittanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample payments into the State account (Revenue Accountant DEMO-0036, Director of Revenue Accounting DEMO-0077),
 * from the accepted monthly returns of DemoRevenueSeeder. Each month's collections are paid in by revenue head early
 * the next month. Months up to three before last are certified, sent to the Accountant-General and acknowledged; the
 * month before that is sent and not yet acknowledged; the month before last is paid in short by one head, its schedule
 * prepared and waiting for the Director to certify; last month has some payments and no schedule yet.
 * Bank references and amounts are fictitious.
 */
class DemoRemittanceSeeder extends Seeder
{
    private mixed $previousTestNow = null;

    public function run(RemittanceService $service): void
    {
        $accountant = User::where('staff_id', 'DEMO-0036')->first();
        $director = User::where('staff_id', 'DEMO-0077')->first();
        if (StateRemittance::exists() || RemittanceSchedule::exists() || ! $accountant || ! $director) {
            return;
        }
        $this->previousTestNow = Carbon::getTestNow();
        $now = CarbonImmutable::now();
        $last = $now->startOfMonth()->subMonthNoOverflow();
        $banks = ['Zenith Bank' => 'KTIRS Revenue Collection Account', 'Jaiz Bank' => 'Katsina State Consolidated Revenue Fund'];

        for ($m = $last->subMonthsNoOverflow(5); $m->lessThanOrEqualTo($last); $m = $m->addMonthNoOverflow()) {
            [$year, $month] = [$m->year, $m->month];
            $heads = RevenueReturnLine::query()->join('revenue_returns', 'revenue_returns.id', '=', 'revenue_return_lines.revenue_return_id')
                ->where('revenue_returns.status', ReturnStatus::Accepted->value)->where('revenue_returns.year', $year)->where('revenue_returns.month', $month)
                ->groupBy('revenue_return_lines.tax_head_id')->orderBy('revenue_return_lines.tax_head_id')
                ->selectRaw('revenue_return_lines.tax_head_id as head, sum(revenue_return_lines.collected) as total')->pluck('total', 'head');
            if ($heads->isEmpty()) {
                continue;
            }
            $monthsAgo = ($last->year - $year) * 12 + $last->month - $month;
            $i = 0;
            foreach ($heads as $headId => $total) {
                $amount = round((float) $total, 2);
                if ($monthsAgo === 1 && $i === 1) {
                    $amount = round($amount * 0.85, -3); // short: the balance is still in the collecting bank
                }
                if ($monthsAgo === 0 && $i >= 2) {
                    break; // last month: only the first payments are in
                }
                if ($amount <= 0) {
                    continue;
                }
                $bank = array_keys($banks)[$i % 2];
                $paid = $m->addMonthNoOverflow()->day(2 + $i)->setTime(11, 0);
                if ($paid->isAfter($now)) {
                    $paid = $now->subDay()->setTime(11, 0);
                }
                $this->atTime($paid, fn () => $service->record([
                    'year' => $year, 'month' => $month, 'paid_on' => $paid->toDateString(), 'bank' => $bank, 'account' => $banks[$bank],
                    'transaction_reference' => 'TRF'.$year.sprintf('%02d', $month).sprintf('%02d', $headId).(4100 + crc32($year.$month.$headId) % 5000),
                    'amount' => $amount, 'tax_head_id' => $headId, 'source' => 'Collections, all offices',
                ], $accountant));
                $i++;
            }
            if ($monthsAgo === 0) {
                continue;
            }

            $due = RemittanceSchedule::dueDate($year, $month);
            $schedule = $this->atTime($due->subDays(2)->setTime(9, 30), fn () => $service->prepare($year, $month,
                $monthsAgo === 1 ? 'One head paid in short: the balance is to follow from the collecting bank.' : null, $accountant));
            if ($monthsAgo === 1) {
                continue;
            }
            $this->atTime($due->subDay()->setTime(14, 0), fn () => $service->certify($schedule, $director));
            $this->atTime($due->setTime(10, 0), fn () => $service->markSent($schedule->fresh(), $due->toDateString(), $accountant));
            if ($monthsAgo >= 3) {
                $ack = $due->addDays(9);
                $this->atTime($ack->setTime(12, 0), fn () => $service->acknowledge($schedule->fresh(), $ack->toDateString(), 'OAG/REV/'.$year.'/'.(300 + $month), $accountant));
            }
        }
    }

    private function atTime(CarbonImmutable $when, callable $fn): mixed
    {
        Carbon::setTestNow($when);
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
