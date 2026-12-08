<?php

namespace App\Console\Commands;

use App\Enums\MeetingStatus;
use App\Models\AgendaItem;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Working days: tells everyone on the list of a meeting on the next working day; tells owners of
 * action points due within two working days, and of those overdue (the day after they fall due, then
 * on Mondays); tells secretaries of items proposed and waiting, and of minutes late, and the chair of
 * minutes waiting for approval; on Mondays, tells chairs and secretaries how many action points of
 * their committees are overdue. One notice per person.
 */
class MeetingReminders extends Command
{
    protected $signature = 'meetings:reminders';

    protected $description = 'Remind staff of meetings, action points due and minutes to approve';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        $next = WorkingDays::add(today(), 1);

        foreach (Meeting::where('status', MeetingStatus::Called->value)->whereBetween('starts_at', [today()->addDay()->startOfDay(), $next->copy()->endOfDay()])
            ->with('committee', 'attendees')->get() as $m) {
            foreach ($m->attendees as $a) {
                $lines[$a->user_id]['meetings'][] = $m->committee->name.', '.$m->starts_at->format('D j M, H:i').' ('.$m->venue.')';
            }
        }

        $soon = WorkingDays::add(today(), 2)->toDateString();
        // Overdue since the last working day (so first told the day after it fell due), or told again on Mondays
        $lastWorkingDay = today()->subDay();
        while ($lastWorkingDay->isWeekend()) {
            $lastWorkingDay = $lastWorkingDay->subDay();
        }
        $yesterday = $lastWorkingDay->toDateString();
        foreach (MeetingAction::live()->open()->where('due_on', '<=', $soon)->get() as $a) {
            $text = Str::limit($a->description, 80).' (due '.$a->due_on->format('j M').')';
            if (! $a->isOverdue()) {
                $lines[$a->owner_id]['due'][] = $text;
            } elseif (today()->isMonday() || $a->due_on->toDateString() >= $yesterday) {
                $lines[$a->owner_id]['overdue'][] = $text;
            }
        }

        foreach (AgendaItem::where('status', AgendaItem::PROPOSED)->with('meeting.committee')->get() as $item) {
            $lines[$item->meeting->committee->secretary_id]['proposals'][] = $item->title;
        }
        foreach (Meeting::whereIn('status', [MeetingStatus::Held->value, MeetingStatus::WithChair->value])->with('committee')->get() as $m) {
            if ($m->status === MeetingStatus::WithChair) {
                $lines[$m->chaired_by]['approve'][] = $m->committee->name.' of '.$m->starts_at->format('j M');
            } elseif ($m->minutesLate()) {
                $lines[$m->committee->secretary_id]['late'][] = $m->committee->name.' of '.$m->starts_at->format('j M');
            }
        }

        if (today()->isMonday()) {
            foreach (MeetingAction::live()->overdue()->with('meeting.committee')->get()->groupBy(fn ($a) => $a->meeting->committee_id) as $list) {
                $c = $list->first()->meeting->committee;
                foreach (array_unique([$c->chair_id, $c->secretary_id]) as $id) {
                    $lines[$id]['committee'][] = $c->name.': '.$list->count();
                }
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['meetings']) ? 'Meeting coming up: '.implode('; ', array_unique($l['meetings'])) : null,
                isset($l['approve']) ? 'Minutes waiting for your approval: '.implode('; ', $l['approve']) : null,
                isset($l['overdue']) ? 'Your action points overdue: '.implode('; ', $l['overdue']) : null,
                isset($l['due']) ? 'Your action points due soon: '.implode('; ', $l['due']) : null,
                isset($l['late']) ? 'Minutes not yet sent for approval: '.implode('; ', $l['late']) : null,
                isset($l['proposals']) ? count($l['proposals']).' item(s) proposed for the agenda, waiting for you' : null,
                isset($l['committee']) ? 'Action points overdue in your committees: '.implode('; ', $l['committee']) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['overdue']) || isset($l['due']) => ['meetings.actions.index', ['status' => 'mine']],
                isset($l['committee']) && ! isset($l['meetings']) => ['meetings.actions.index', ['status' => 'overdue']],
                isset($l['approve']) || isset($l['late']) => ['meetings.index', ['status' => 'minutes']],
                default => ['meetings.index', []],
            };
            $user->notify(new OfficeNotice('Meetings: reminder', Str::limit(implode('. ', $parts).'.', 900), $route, $params, 'Meetings'));
            $sent++;
        }
        $this->info("Sent {$sent} meeting reminder(s).");

        return self::SUCCESS;
    }
}
