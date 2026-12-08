<?php

namespace Database\Seeders;

use App\Models\Committee;
use App\Models\Directorate;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Files\FileService;
use App\Services\Meetings\MeetingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample meetings for the DEMO users. Two committees, each with a file for its minutes:
 *  - the Executive Management Committee (EXCOM): the Executive Chairman chairs, the P.A. to the
 *    Executive Chairman is secretary, the four Executive Directors are members. Last month's
 *    meeting is approved, with an action point done, one overdue and one open; the next meeting
 *    has been called for later this week, and an Executive Director has proposed an item;
 *  - the Administration and General Services management meeting (AGSDM): the Director chairs, the
 *    Senior Revenue Officer is secretary. One meeting approved, last week's minutes are with the
 *    chair, and the next meeting is being prepared.
 */
class DemoMeetingsSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(MeetingService $meetings, FileService $files): void
    {
        if (Committee::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $ids = ['DEMO-0001', 'DEMO-0002', 'DEMO-0003', 'DEMO-0004', 'DEMO-0005', 'DEMO-0032', 'DEMO-0016', 'DEMO-0017', 'DEMO-0018', 'DEMO-0031', 'DEMO-0035', 'DEMO-0054', 'DEMO-0051'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        [$ec, $pa, $edRod, $edCsd, $edScd, $edDsd] = [$p['DEMO-0001'], $p['DEMO-0032'], $p['DEMO-0002'], $p['DEMO-0003'], $p['DEMO-0004'], $p['DEMO-0005']];
        [$agsd, $yusuf, $khadija, $registry, $store, $transport, $ict] = [$p['DEMO-0016'], $p['DEMO-0017'], $p['DEMO-0018'], $p['DEMO-0031'], $p['DEMO-0035'], $p['DEMO-0054'], $p['DEMO-0051']];
        $agsdDir = Directorate::where('abbreviation', 'AGSD')->first();

        // ---- The committees and their files ----
        $excomFile = $this->at(120, fn () => $files->open(['title' => 'Executive Management Committee: minutes and papers', 'category' => 'subject', 'classification' => 'confidential',
            'directorate_id' => null, 'custodian_id' => $pa->id], $ec));
        $excom = $this->at(120, fn () => $meetings->saveCommittee(null, ['name' => 'Executive Management Committee', 'code' => 'EXCOM', 'chair_id' => $ec->id, 'secretary_id' => $pa->id,
            'file_id' => $excomFile->id, 'is_active' => true, 'description' => 'The Executive Chairman and the Executive Directors. Meets monthly on the second Thursday.'],
            [$edRod->id, $edCsd->id, $edScd->id, $edDsd->id], $ec));
        $agsdFile = $this->at(120, fn () => $files->open(['title' => 'AGSD management meeting: minutes', 'category' => 'subject', 'classification' => 'restricted',
            'directorate_id' => $agsdDir->id, 'custodian_id' => $yusuf->id], $agsd));
        $agsdm = $this->at(120, fn () => $meetings->saveCommittee(null, ['name' => 'Administration and General Services management meeting', 'code' => 'AGSDM', 'chair_id' => $agsd->id,
            'secretary_id' => $yusuf->id, 'file_id' => $agsdFile->id, 'is_active' => true, 'description' => 'The Director and the heads of the units in the directorate. Meets every month.'],
            [$khadija->id, $registry->id, $store->id, $transport->id], $agsd));

        // ---- EXCOM: last month's meeting, approved ----
        $held = $this->weekday(28);
        $m = $this->called($meetings, $excom, $pa, $held, 'Board room, headquarters', [
            ['title' => 'Revenue performance, January to October', 'presenter_id' => $edRod->id, 'brief' => 'Collections against the target by tax head and by area office.'],
            ['title' => 'Draft budget for next year', 'presenter_id' => $edCsd->id],
            ['title' => 'Interruptions to the TMS at the area offices', 'presenter_id' => $edDsd->id],
        ]);
        $actions = $this->hold($meetings, $m, $pa, $ec, $held, [$ec->id => 'present', $pa->id => 'present', $edRod->id => 'present', $edCsd->id => 'present', $edScd->id => 'apology', $edDsd->id => 'present'], [
            'Revenue performance, January to October' => ['Collections are at 87% of the target for the period. Funtua and Malumfashi area offices are below 80%; PAYE from the MDAs is behind.', 'The Executive Director, Revenue Operations to meet the area controllers below 80% and report at the next meeting.'],
            'Draft budget for next year' => ['The draft was presented. Members asked for the capital items to be ranked.', 'Approved subject to the capital items being ranked by priority.'],
            'Interruptions to the TMS at the area offices' => ['Three area offices lost the TMS for more than a day in October because of the network links.', 'The Director, ICT to report on the cause and on a second link for each area office.'],
        ], [
            ['description' => 'Meet the area controllers below 80% and report to the next meeting', 'owner_id' => $edRod->id, 'due' => 10, 'item' => 'Revenue performance, January to October', 'done' => 12],
            ['description' => 'Rank the capital items in the draft budget and send it back to members', 'owner_id' => $edCsd->id, 'due' => 8, 'item' => 'Draft budget for next year'],
            ['description' => 'Report on the TMS interruptions and the cost of a second link for each area office', 'owner_id' => $ict->id, 'due' => -6, 'item' => 'Interruptions to the TMS at the area offices'],
        ], $held - 3);
        $this->at(20, fn () => $meetings->progress($actions[1], 'The directorates have sent their rankings; two are outstanding.', $edCsd));

        // ---- EXCOM: the next meeting, called for later this week, with an item proposed ----
        $next = $this->weekday(-3);
        $m = $this->called($meetings, $excom, $pa, $next, 'Board room, headquarters', [
            ['title' => 'Revenue performance, January to November', 'presenter_id' => $edRod->id],
            ['title' => 'Staff promotion exercise', 'presenter_id' => $edCsd->id],
        ], 2);
        $this->at(1, fn () => $meetings->addItem($m, ['title' => 'Enforcement against the MDAs not remitting PAYE', 'brief' => 'Four MDAs have not remitted PAYE since August.'], null, $edScd));

        // ---- AGSD: two months ago, approved, everything done ----
        $held = $this->weekday(45);
        $m = $this->called($meetings, $agsdm, $yusuf, $held, 'Director\'s office', [
            ['title' => 'Vehicles due for service', 'presenter_id' => $transport->id],
            ['title' => 'Stationery for the last quarter', 'presenter_id' => $store->id],
        ]);
        $actions = $this->hold($meetings, $m, $yusuf, $agsd, $held, [$agsd->id => 'present', $yusuf->id => 'present', $khadija->id => 'present', $registry->id => 'present', $store->id => 'present', $transport->id => 'absent'], [
            'Vehicles due for service' => ['Five vehicles are past their service date.', 'Transport to send the five to the workshop in turn.'],
            'Stationery for the last quarter' => ['The requisitions from the directorates were reviewed.', 'Issue against the approved requisitions only.'],
        ], [
            ['description' => 'Send the five vehicles past their service date to the workshop', 'owner_id' => $transport->id, 'due' => 30, 'item' => 'Vehicles due for service', 'done' => 33],
            ['description' => 'Tell the directorates that stationery is issued against approved requisitions only', 'owner_id' => $store->id, 'due' => 28, 'item' => 'Stationery for the last quarter', 'done' => 30],
        ], $held - 2);

        // ---- AGSD: last week's meeting, minutes with the Director ----
        $held = $this->weekday(6);
        $m = $this->called($meetings, $agsdm, $yusuf, $held, 'Director\'s office', [
            ['title' => 'Registry: files not returned', 'presenter_id' => $registry->id],
            ['title' => 'End of year leave roster', 'presenter_id' => $khadija->id],
        ]);
        $this->hold($meetings, $m, $yusuf, $agsd, $held, [$agsd->id => 'present', $yusuf->id => 'present', $khadija->id => 'present', $registry->id => 'present', $store->id => 'apology', $transport->id => 'present'], [
            'Registry: files not returned' => ['Fourteen files have been out for more than a month.', 'Registry to write to the holders; the Director to raise the list at the management meeting.'],
            'End of year leave roster' => ['The roster was presented.', 'Approved.'],
        ], [
            ['description' => 'Write to the holders of the files out for more than a month', 'owner_id' => $registry->id, 'due' => -4, 'item' => 'Registry: files not returned'],
        ], null);

        // ---- AGSD: the next meeting, being prepared ----
        $this->at(0, fn () => $meetings->create($agsdm, ['title' => '', 'starts_at' => $this->day($this->weekday(-14), 10), 'venue' => 'Director\'s office'], $yusuf));
    }

    /** A meeting of $committee prepared and called, starting $daysAgo days ago at 10:00 (in the future when negative). */
    private function called(MeetingService $meetings, Committee $committee, User $by, int $daysAgo, string $venue, array $items, ?int $noticeDaysAgo = null): Meeting
    {
        $prepared = $noticeDaysAgo ?? $daysAgo + 7;
        $m = $this->at($prepared, fn () => $meetings->create($committee, ['title' => '', 'starts_at' => $this->day($daysAgo, 10), 'venue' => $venue], $by));
        foreach ($items as $item) {
            $this->at($prepared, fn () => $meetings->addItem($m, $item, null, $by));
        }
        $this->at($prepared, fn () => $meetings->sendNotice($m->fresh(), $by));

        return $m->fresh();
    }

    /**
     * Held: attendance, the minutes and the action points written up, sent to the chair and, when
     * $approvedDaysAgo is set, approved then (and the action points marked done when 'done' is set).
     * 'due' and 'done' are days ago.
     */
    private function hold(MeetingService $meetings, Meeting $m, User $secretary, User $chair, int $daysAgo, array $attendance, array $minutes, array $actions, ?int $approvedDaysAgo): array
    {
        $this->at($daysAgo, fn () => $meetings->markHeld($m->fresh(), $secretary), 14);
        $items = $m->items()->pluck('id', 'title');
        foreach ($items as $title => $id) {
            if (str_starts_with($title, 'Confirmation of the minutes')) {
                $minutes[$title] ??= ['The minutes of the last meeting were read and confirmed as a true record.', 'Confirmed.'];
            } elseif ($title === 'Matters arising') {
                $minutes[$title] ??= ['The action points from the last meeting were reviewed one by one.', 'Open action points to be followed up by their owners.'];
            }
        }
        $this->at($daysAgo, function () use ($meetings, $m, $secretary, $chair, $attendance, $minutes, $items) {
            $meetings->recordAttendance($m->fresh(), $attendance, $chair->id, $secretary);
            $meetings->saveMinutes($m->fresh(), collect($minutes)->mapWithKeys(fn ($v, $title) => [$items[$title] => ['minutes' => $v[0], 'decision' => $v[1]]])->all(), $secretary);
        }, 15);
        $made = [];
        foreach ($actions as $a) {
            $made[] = $this->at($daysAgo, fn () => $meetings->addAction($m->fresh(), ['description' => $a['description'], 'owner_id' => $a['owner_id'], 'due_on' => $this->day($a['due']),
                'agenda_item_id' => $items[$a['item']] ?? null], $secretary), 15);
        }
        $sent = $approvedDaysAgo === null ? max(0, $daysAgo - 3) : $approvedDaysAgo + 1;
        $this->at($sent, fn () => $meetings->sendMinutes($m->fresh(), $secretary), 11);
        if ($approvedDaysAgo !== null) {
            $this->at($approvedDaysAgo, fn () => $meetings->approveMinutes($m->fresh(), $chair), 12);
            foreach ($actions as $i => $a) {
                if (isset($a['done'])) {
                    $owner = User::find($a['owner_id']);
                    $this->at($a['done'], fn () => $meetings->done($made[$i]->fresh(), 'Done, as agreed.', $owner), 13);
                }
            }
        }

        return $made;
    }

    /** The weekday nearest $daysAgo days ago, going further back (or, for a future day, further on). */
    private function weekday(int $daysAgo): int
    {
        while ($this->now->subDays($daysAgo)->isWeekend()) {
            $daysAgo += $daysAgo >= 0 ? 1 : -1;
        }

        return $daysAgo;
    }

    private function day(int $daysAgo, ?int $hour = null): string
    {
        $on = $this->now->subDays($daysAgo);

        return $hour === null ? $on->toDateString() : $on->setTime($hour, 0)->format('Y-m-d H:i');
    }

    private function at(int $daysAgo, callable $fn, int $hour = 9): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime($hour, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
