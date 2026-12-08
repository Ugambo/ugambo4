<?php

namespace App\Console\Commands;

use App\Models\ReplyTracker;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Office;
use App\Support\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Working days: tells officers of replies due within two working days; of replies overdue, the officer
 * and the office's P.A.s (the day after they fall due, then on Mondays); of replies awaited past their
 * date, the officer and the P.A.s, to send a reminder; and on Mondays tells each EC and ED how many
 * replies of their office are overdue. One notice per person.
 */
class CorrespondenceReminders extends Command
{
    protected $signature = 'correspondence:reminders';

    protected $description = 'Remind officers and offices of replies due, overdue and awaited';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        $soon = WorkingDays::add(today(), 2)->toDateString();
        $lastWorkingDay = today()->subDay();
        while ($lastWorkingDay->isWeekend()) {
            $lastWorkingDay = $lastWorkingDay->subDay();
        }
        $yesterday = $lastWorkingDay->toDateString();
        $pas = [];
        $pasOf = function (?int $officeId) use (&$pas) {
            return $pas[$officeId] ??= $officeId ? User::active()->where('pa_to_id', $officeId)->pluck('id')->all() : [];
        };

        foreach (ReplyTracker::open()->where('due_on', '<=', $soon)->with('document')->get() as $t) {
            $text = Str::limit($t->document->subject, 70).' ('.$t->party().', due '.$t->due_on->format('j M').')';
            $tellNow = today()->isMonday() || $t->due_on->toDateString() >= $yesterday;
            if (! $t->isOverdue()) {
                if ($t->isOwed()) {
                    $lines[$t->officer_id]['due'][] = $text;
                }

                continue;
            }
            if (! $tellNow) {
                continue;
            }
            $key = $t->isOwed() ? 'overdue' : 'awaited';
            $lines[$t->officer_id][$key][] = $text;
            foreach ($pasOf($t->office_id) as $id) {
                if ($id !== $t->officer_id) {
                    $lines[$id][$t->isOwed() ? 'office' : 'awaited'][] = $text.($t->isOwed() ? ', with '.($t->officer?->name ?? '—') : '');
                }
            }
        }

        if (today()->isMonday()) {
            foreach (ReplyTracker::overdue()->get()->groupBy('office_id') as $officeId => $list) {
                $owed = $list->where('direction', ReplyTracker::OWED)->count();
                $awaited = $list->where('direction', ReplyTracker::AWAITED)->count();
                $lines[(int) $officeId]['summary'][] = trim(($owed ? $owed.' repl'.($owed === 1 ? 'y' : 'ies').' we owe' : '').($owed && $awaited ? ', ' : '')
                    .($awaited ? $awaited.' repl'.($awaited === 1 ? 'y' : 'ies').' we await' : ''));
            }
        }
        unset($lines[0], $lines['']);

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['overdue']) ? 'Replies you owe, overdue: '.implode('; ', $l['overdue']) : null,
                isset($l['due']) ? 'Replies you owe, due soon: '.implode('; ', $l['due']) : null,
                isset($l['office']) ? 'Replies overdue in your office (chase them): '.implode('; ', $l['office']) : null,
                isset($l['awaited']) ? 'No reply yet (send a reminder): '.implode('; ', array_unique($l['awaited'])) : null,
                isset($l['summary']) ? 'Overdue in the '.Office::label($user).': '.implode('; ', $l['summary']) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['overdue']) || isset($l['due']) => ['correspondence.index', ['mine' => 1]],
                isset($l['office']) || isset($l['summary']) => ['correspondence.index', ['status' => 'overdue']],
                default => ['correspondence.index', ['direction' => 'awaited', 'status' => 'overdue']],
            };
            $user->notify(new OfficeNotice('Correspondence: reminder', Str::limit(implode('. ', $parts).'.', 900), $route, $params, 'Correspondence'));
            $sent++;
        }
        $this->info("Sent {$sent} correspondence reminder(s).");

        return self::SUCCESS;
    }
}
