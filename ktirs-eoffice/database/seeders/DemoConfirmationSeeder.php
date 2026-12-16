<?php

namespace Database\Seeders;

use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Models\Confirmation;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Hr\ConfirmationService;
use App\Support\AppraisalAccess;
use App\Support\HrAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample confirmations of appointment. The demo staff were appointed years ago, so they are given a
 * date of confirmation two years after first appointment; five junior officers are then given recent
 * appointments, to show each stage: due and not started, report asked for and overdue, recommended
 * and waiting for the EC, confirmed (with the letter), and probation extended (with the new
 * confirmation that follows). HR: DEMO-0030 (or any HR manager); the EC decides.
 */
class DemoConfirmationSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(ConfirmationService $service): void
    {
        if (Confirmation::exists()) {
            return;
        }
        $hr = User::where('staff_id', 'DEMO-0030')->first() ?? AppraisalAccess::managers()->first();
        $ec = HrAccess::chairman();
        if (! $hr || ! $ec) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        // Five junior officers with a head on record, not HR's own officer
        $picked = StaffRecord::inService()->where('rank', Rank::Staff->value)->whereNotNull('user_id')->where('user_id', '!=', $hr->id)
            ->with('department', 'directorate')->orderBy('id')->get()
            ->filter(fn (StaffRecord $s) => HrAccess::immediateHead($s) !== null)->values()->slice(2, 5)->values();

        // Everyone else appointed long ago was confirmed two years after first appointment
        StaffRecord::whereNull('date_of_confirmation')->whereNotNull('date_of_first_appointment')->whereNotIn('id', $picked->pluck('id'))
            ->where('date_of_first_appointment', '<', $this->now->subYears(3)->toDateString())->where('status', StaffStatus::Active->value)
            ->each(fn (StaffRecord $s) => $s->forceFill(['date_of_confirmation' => CarbonImmutable::parse($s->date_of_first_appointment)->addYears(2)->toDateString()])->saveQuietly());
        if ($picked->count() < 5) {
            return;
        }
        $appoint = fn (StaffRecord $s, int $monthsAgo, int $days = 0) => $s->forceFill([
            'date_of_first_appointment' => $this->now->subMonths($monthsAgo)->subDays($days)->toDateString(), 'date_of_confirmation' => null,
        ])->saveQuietly();
        $report = fn (Confirmation $c, string $rec, array $scores, string $text) => $service->report($c->fresh(), [
            'scores' => array_combine(array_keys(Confirmation::FACTORS), $scores), 'report' => $text, 'head_recommendation' => $rec,
        ], $c->fresh()->reporter);

        [$due, $overdue, $waiting, $confirmed, $extended] = $picked->all();
        $appoint($due, 23);                               // falls due next month: on HR's list, not started
        $appoint($overdue, 24, 10);                       // report asked for three weeks ago, still not in
        $this->at(21, fn () => $service->open($overdue->fresh(), null, $hr));

        $appoint($waiting, 24, 20);                       // reported and recommended, with the EC
        $c = $this->at(25, fn () => $service->open($waiting->fresh(), null, $hr));
        $this->at(18, fn () => $report($c, 'confirm', [4, 4, 4, 5], 'Hard-working and courteous; learns quickly. Reliable with collections.'));
        $this->at(15, fn () => $service->recommend($c->fresh(), ['hr_recommendation' => 'confirm', 'hr_note' => 'Appraisal and attendance records are good.'], $hr));

        $appoint($confirmed, 26);                         // confirmed last month, letter issued
        $c = $this->at(70, fn () => $service->open($confirmed->fresh(), null, $hr));
        $this->at(62, fn () => $report($c, 'confirm', [5, 4, 4, 4], 'A dependable officer who has settled well into the unit.'));
        $this->at(58, fn () => $service->recommend($c->fresh(), ['hr_recommendation' => 'confirm'], $hr));
        $this->at(50, fn () => $service->decide($c->fresh(), ['decision' => 'confirm', 'effective_on' => $c->due_on->toDateString()], $ec));

        $appoint($extended, 27);                          // probation extended by six months
        $c = $this->at(90, fn () => $service->open($extended->fresh(), null, $hr));
        $this->at(80, fn () => $report($c, 'extend', [3, 3, 2, 3], 'Often late, and work needs close supervision. Has improved in recent months.'));
        $this->at(76, fn () => $service->recommend($c->fresh(), ['hr_recommendation' => 'extend', 'extend_months' => 6, 'hr_note' => 'Attendance record shows frequent lateness.'], $hr));
        $this->at(70, fn () => $service->decide($c->fresh(), ['decision' => 'extend', 'extend_months' => 6, 'effective_on' => $c->due_on->toDateString(),
            'decision_note' => 'Your punctuality and the standard of your work must improve during the extended period.'], $ec));
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
