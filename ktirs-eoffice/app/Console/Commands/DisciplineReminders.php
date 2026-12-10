<?php

namespace App\Console\Commands;

use App\Enums\DisciplineStatus;
use App\Models\DisciplinaryCase;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Hr\DisciplineService;
use App\Support\DisciplineAccess;
use App\Support\HrAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days: closes decided cases whose time to appeal has passed; reminds an officer whose reply to a
 * query is due by the next working day, and tells them, the issuer and the discipline officers once it is
 * overdue; tells the panel and the officer of a hearing on the next working day; and chases whoever holds
 * the next step (to consider a reply, set up a panel, report, decide or decide an appeal) once the case
 * has waited longer than the setting. One notice per person.
 */
class DisciplineReminders extends Command
{
    protected $signature = 'discipline:reminders';

    protected $description = 'Close unappealed disciplinary cases and remind those who hold the next step';

    public function handle(DisciplineService $service): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $closed = DisciplinaryCase::where('status', DisciplineStatus::Decided->value)->where('appeal_due_on', '<', today()->toDateString())->get()
            ->filter(fn ($c) => $service->closeUnappealed($c))->count();

        $lines = [];
        $add = function (?int $id, string $key, DisciplinaryCase $c) use (&$lines) {
            if ($id) {
                $lines[$id][$key][$c->id] = $c->number;
            }
        };
        $officers = DisciplineAccess::officers()->pluck('id')->all();
        $nextDay = WorkingDays::add(today(), 1)->toDateString();
        $cutoff = WorkingDays::overdueCutoff((int) Setting::get('discipline_decision_days', 5));

        foreach (DisciplinaryCase::where('status', DisciplineStatus::Query->value)->where('reply_due_on', '<=', $nextDay)->get() as $c) {
            if ($c->reply_due_on->lt(today())) {
                $add($c->user_id, 'replyLate', $c);
                $add($c->issued_by, 'othersLate', $c);
                foreach ($officers as $id) {
                    $add($id, 'othersLate', $c);
                }
            } else {
                $lines[$c->user_id]['replyDue'][$c->id] = $c->number.' (by '.$c->reply_due_on->format('j M').')';
            }
        }
        foreach (DisciplinaryCase::where('status', DisciplineStatus::Panel->value)->whereNotNull('hearing_on')->whereBetween('hearing_on', [today()->addDay()->toDateString(), $nextDay])->with('panel')->get() as $c) {
            foreach ([$c->panel_chair_id, ...$c->panel->pluck('id')->all()] as $id) {
                $add($id, 'hearing', $c);
            }
            $add($c->user_id, 'myHearing', $c);
        }
        $ec = HrAccess::chairman()?->id;
        $hcm = HrAccess::department()?->head_user_id;
        foreach (DisciplinaryCase::whereIn('status', [DisciplineStatus::Replied->value, DisciplineStatus::Panel->value, DisciplineStatus::Decision->value, DisciplineStatus::Appeal->value])
            ->where('updated_at', '<', $cutoff)->get() as $c) {
            match ($c->status) {
                DisciplineStatus::Replied => $add($c->issued_by, 'consider', $c),
                DisciplineStatus::Panel => ! $c->panel_chair_id ? array_map(fn ($id) => $add($id, 'setPanel', $c), $officers)
                    : ($c->hearing_on?->lt(today()) ? $add($c->panel_chair_id, 'report', $c) : null),
                DisciplineStatus::Decision => $add($c->decision_level === 'hcm' ? $hcm : $ec, 'decide', $c),
                DisciplineStatus::Appeal => $add($ec, 'appeal', $c),
                default => null,
            };
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $list = fn ($k) => implode(', ', array_unique($l[$k]));
            $parts = array_filter([
                isset($l['replyLate']) ? 'Your reply to query '.$list('replyLate').' is overdue' : null,
                isset($l['replyDue']) ? 'Your reply is due on query '.$list('replyDue') : null,
                isset($l['myHearing']) ? 'Your disciplinary hearing on '.$list('myHearing').' is on the next working day' : null,
                isset($l['hearing']) ? 'Disciplinary hearing on the next working day: '.$list('hearing') : null,
                isset($l['othersLate']) ? 'Reply to query overdue: '.$list('othersLate') : null,
                isset($l['consider']) ? 'Reply to consider: '.$list('consider') : null,
                isset($l['setPanel']) ? 'Panel to set up: '.$list('setPanel') : null,
                isset($l['report']) ? 'Panel report to send: '.$list('report') : null,
                isset($l['decide']) ? 'Disciplinary case for your decision: '.$list('decide') : null,
                isset($l['appeal']) ? 'Appeal for your decision: '.$list('appeal') : null,
            ]);
            $own = isset($l['replyLate']) || isset($l['replyDue']) || isset($l['myHearing']);
            $one = count($l) === 1 && count(reset($l)) === 1 ? array_key_first(reset($l)) : null;
            $user->notify(new OfficeNotice('Discipline: action due', implode('. ', $parts).'.', $one ? 'hr.discipline.show' : 'hr.discipline.index',
                $one ? [$one] : ['status' => $own ? 'open' : 'to_me'], 'Discipline'));
            $sent++;
        }
        $this->info("Closed {$closed} unappealed case(s). Sent {$sent} discipline reminder(s).");

        return self::SUCCESS;
    }
}
