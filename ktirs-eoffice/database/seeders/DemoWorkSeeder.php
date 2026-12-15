<?php

namespace Database\Seeders;

use App\Models\Directive;
use App\Models\Task;
use App\Models\User;
use App\Services\Work\DirectiveService;
use App\Services\Work\TaskService;
use App\Support\DirectiveAccess;
use App\Support\WorkingDays;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample directives and tasks: the EC's directives to Directors (one part being worked on, one reported done and
 * waiting for the EC, one accepted, one overdue), a Director's directive to officers (one passed on as a task), a
 * finished directive, and tasks on the boards of DEMO-0010 and DEMO-0011. Everything is fictitious.
 */
class DemoWorkSeeder extends Seeder
{
    public function run(DirectiveService $directives, TaskService $tasks): void
    {
        $u = User::where('staff_id', 'like', 'DEMO-%')->get()->keyBy('staff_id');
        $ec = $u['DEMO-0001'] ?? null;
        $fod = $u['DEMO-0010'] ?? null;
        $officer = $u['DEMO-0011'] ?? null;
        if (Directive::exists() || ! $ec || ! $fod || ! $officer) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $previous = Carbon::getTestNow();
        $today = today();
        $at = function (int $workingDaysAgo, int $hour = 10) use ($today) {
            $d = $today->copy();
            for ($i = 0; $i < $workingDaysAgo; $i++) {
                do {
                    $d = $d->copy()->subDay();
                } while (! WorkingDays::isWorkingDay($d));
            }
            Carbon::setTestNow($d->copy()->setTime($hour, 0));
        };
        $part = fn (Directive $d, User $who) => $d->assignments()->where('user_id', $who->id)->first();
        $under = fn (User $boss, array $ids) => collect($ids)->map(fn ($id) => $u[$id] ?? null)->filter(fn ($x) => $x && DirectiveAccess::canDirect($boss, $x))->values();

        try {
            // 1. The EC to three Directors: revenue drive, due in a few days
            $directors = $under($ec, ['DEMO-0010', 'DEMO-0013', 'DEMO-0038']);
            $at(8, 9);
            $drive = $directives->issue($ec, [
                'subject' => 'Fourth-quarter revenue drive: weekly progress',
                'instruction' => "Each department is to step up collection for the last quarter.\n\n1. Name an officer to lead the drive in your department.\n2. Visit the ten largest defaulters on your list and agree a payment plan with each.\n3. Report progress to my office every week until the end of the year.",
                'urgency' => 'urgent', 'due_on' => WorkingDays::add(today(), 11)->toDateString(),
            ], $directors->pluck('id')->all(), [], $ec);
            foreach ($directors as $i => $d) {
                $a = $part($drive, $d);
                $at(7 - $i, 11);
                $directives->acknowledge($a, $d);
                $at(5 - $i, 15);
                $directives->report($a, 40, 'Lead officer named; six of the ten defaulters visited.', false, [], $d);
                if ($i >= 1) {
                    $at(3, 12);
                    $directives->report($a->fresh(), 100, 'All ten visited. Eight payment plans agreed; two referred to Legal Services. Schedule of plans sent to the EC\'s office.', true, [], $d);
                }
                if ($i === 2) {
                    $at(2, 10);
                    $directives->review($a->fresh(), true, 'Well done.', $ec);
                }
                if ($i === 0) {
                    $at(1, 16);
                    $directives->report($a->fresh(), 60, 'Seven visited; three payment plans signed.', false, [], $d);
                }
            }

            // 2. The EC to the Director of Human Capital: training needs, overdue
            if (($hcm = $u['DEMO-0066'] ?? null) && DirectiveAccess::canDirect($ec, $hcm)) {
                $at(12, 10);
                $needs = $directives->issue($ec, [
                    'subject' => 'Training needs for next year',
                    'instruction' => 'Collect the training needs of every department and send me a costed list before the budget is fixed.',
                    'urgency' => 'normal', 'due_on' => WorkingDays::add(today(), 9)->toDateString(),
                ], [$hcm->id], [], $ec);
                $at(11, 9);
                $directives->acknowledge($part($needs, $hcm), $hcm);

                // ... and a finished one: the Director of Human Capital to the HR officer
                if (($hrOfficer = $u['DEMO-0030'] ?? null) && DirectiveAccess::canDirect($hcm, $hrOfficer)) {
                    $at(10, 10);
                    $nominal = $directives->issue($hcm, [
                        'subject' => 'Update the nominal roll',
                        'instruction' => 'Bring the nominal roll up to date with the postings and promotions of this year, and send me the updated copy.',
                        'urgency' => 'normal', 'due_on' => WorkingDays::add(today(), 7)->toDateString(),
                    ], [$hrOfficer->id], [], $hcm);
                    $a = $part($nominal, $hrOfficer);
                    $at(9, 11);
                    $directives->acknowledge($a, $hrOfficer);
                    $at(6, 14);
                    $directives->report($a->fresh(), 100, 'Nominal roll updated: 14 postings and 9 promotions entered. Copy on the HR file.', true, [], $hrOfficer);
                    $at(5, 10);
                    $directives->review($a->fresh(), true, null, $hcm);
                }
            }

            // 3. The Director, Field Operations, to officers: one reported done, one passed on as a task
            $team = $under($fod, ['DEMO-0011', 'DEMO-0040']);
            if ($team->isNotEmpty()) {
                $at(4, 9);
                $list = $directives->issue($fod, [
                    'subject' => 'Defaulters list for the area offices',
                    'instruction' => 'Update the list of defaulters for your office with the amounts owed as at the end of last month, and mark those already on a payment plan.',
                    'urgency' => 'normal', 'due_on' => WorkingDays::add(today(), 7)->toDateString(),
                ], $team->pluck('id')->all(), [], $fod);
                foreach ($team as $i => $m) {
                    $a = $part($list, $m);
                    $at(3, 10 + $i);
                    $directives->acknowledge($a, $m);
                    if ($i === 0) {
                        $at(1, 14);
                        $directives->report($a->fresh(), 100, 'Headquarters list updated: 46 defaulters, 12 on payment plans. Attached to the department file.', true, [], $m);
                    } elseif (($helper = $u['DEMO-0041'] ?? null) && DirectiveAccess::canAssign($m, $helper)) {
                        $at(2, 9);
                        $t = $directives->delegate($a->fresh(), $helper, ['title' => 'Funtua defaulters list', 'description' => 'Bring the Funtua list up to date and give it to me by Thursday.', 'due_on' => WorkingDays::add(today(), 2)->toDateString(), 'urgency' => 'normal'], $m);
                        $at(1, 11);
                        $tasks->progress($t, 'progress', 50, 'Half the files checked.', [], $helper);
                    }
                }
            }

            // 4. Tasks on the boards
            if (DirectiveAccess::canAssign($fod, $officer)) {
                $mk = function (int $ago, User $from, User $to, string $title, ?int $dueIn, string $urgency = 'normal', ?string $desc = null) use ($at, $tasks) {
                    $at($ago, 9);

                    return $tasks->create($from, $to, ['title' => $title, 'description' => $desc, 'urgency' => $urgency,
                        'due_on' => $dueIn === null ? null : WorkingDays::add(today(), $dueIn)->toDateString()], [], $from);
                };
                $mk(1, $fod, $officer, 'Prepare the monthly collection summary', 4, 'normal', 'Collections by tax head and by area office, with last month and the same month last year.');
                $t = $mk(5, $fod, $officer, 'Draft reply to the Chamber of Commerce', 2, 'urgent', 'They asked about the new presumptive tax rates. Keep it to one page.');
                $at(4, 10);
                $tasks->progress($t, 'start', 0, null, [], $officer);
                $at(2, 15);
                $tasks->progress($t->fresh(), 'progress', 60, 'First draft written; checking the rates with Tax Administration.', [], $officer);
                $t = $mk(6, $fod, $officer, 'Check the Funtua area office returns', 3);
                $at(3, 10);
                $tasks->progress($t, 'start', 0, null, [], $officer);
                $at(1, 15);
                $tasks->progress($t->fresh(), 'done', 100, 'Checked; two returns queried, the rest in order.', [], $officer);
                $t = $mk(9, $fod, $officer, 'Compile the list of market associations', 3);
                $at(8, 10);
                $tasks->progress($t, 'done', 100, 'List of 23 associations with contact persons sent.', [], $officer);
                $at(7, 9);
                $tasks->review($t->fresh(), true, null, $fod);
                $t = $mk(8, $fod, $officer, 'Visit the new filling stations on the Daura road', 4); // overdue
                $at(7, 11);
                $tasks->progress($t, 'start', 0, null, [], $officer);
            }
            foreach ([['Renew my staff ID card', 3], ['Read the new collection guidelines', null], ['Book the vehicle for Thursday\'s visit', 1]] as $i => [$title, $due]) {
                $at(2, 8);
                $t = $tasks->create($officer, $officer, ['title' => $title, 'urgency' => 'normal', 'due_on' => $due === null ? null : WorkingDays::add(today(), $due)->toDateString()], [], $officer);
                if ($i === 2) {
                    $at(1, 9);
                    $tasks->progress($t, 'done', 100, null, [], $officer);
                }
            }
            $at(1, 8);
            $tasks->create($fod, $fod, ['title' => 'Prepare for the management meeting', 'urgency' => 'normal', 'due_on' => WorkingDays::add(today(), 2)->toDateString()], [], $fod);
            if (($pa = $u['DEMO-0032'] ?? null) && DirectiveAccess::canAssign($ec, $pa)) {
                $tasks->create($ec, $pa, ['title' => 'Arrange the end-of-year staff meeting', 'description' => 'Hall, public address system and refreshments for about 400 staff.', 'urgency' => 'normal', 'due_on' => WorkingDays::add(today(), 10)->toDateString()], [], $ec);
            }
        } finally {
            Carbon::setTestNow($previous);
        }
        $this->command?->line('  Directives: '.Directive::count().', tasks: '.Task::count().'.');
    }
}
