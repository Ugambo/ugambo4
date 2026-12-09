<?php

namespace App\Console\Commands;

use App\Enums\TravelStatus;
use App\Models\TravelRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\TravelAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days: reminds heads of unit and approving officers of travel requests waiting more than a
 * working day; tells Finance & Accounts of advances to pay for trips leaving within three working
 * days and of retirements waiting to be checked; and tells travellers, on the first working day after they are back, two
 * working days before the retirement is due, on the day it is due, and weekly once overdue (Finance
 * too, on Mondays). One notice per person.
 */
class TravelReminders extends Command
{
    protected $signature = 'travel:reminders';

    protected $description = 'Remind approvers, Finance & Accounts and travellers of travel to approve, advances to pay and retirements due';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];

        foreach (TravelRequest::pending()->get() as $t) {
            $id = $t->status === TravelStatus::Recommendation ? $t->recommender_id : $t->approver_id;
            $since = $t->recommended_at ?? $t->created_at;
            if ($id && WorkingDays::between($since, now()) >= 1) {
                $lines[$id]['decide'] = ($lines[$id]['decide'] ?? 0) + 1;
            }
        }

        $finance = TravelAccess::finance()->pluck('id');
        $soon = WorkingDays::add(today(), 3)->toDateString();
        $toPay = TravelRequest::where('status', TravelStatus::Approved->value)->where('advance_requested', '>', 0)->where('departs_on', '<=', $soon)->pluck('number')->all();
        $toCheck = TravelRequest::where('status', TravelStatus::Retiring->value)->count();
        $overdue = [];

        foreach (TravelRequest::whereIn('status', [TravelStatus::Approved->value, TravelStatus::Advanced->value])->where('returns_on', '<', today()->toDateString())->get() as $t) {
            $by = $t->retireBy();
            $left = $t->retirementOverdue() ? -1 : WorkingDays::between(today(), $by);
            $due = match (true) {
                WorkingDays::between($t->returns_on, today()) === 1 => 'back',
                $left === 2 => 'soon',
                $by->isToday() => 'today',
                $left < 0 && today()->isMonday() => 'overdue',
                default => null,
            };
            if ($due) {
                $lines[$t->traveller_id]['retire'][] = $t->number.' ('.$t->destination.'): '.match ($due) {
                    'back' => 'welcome back; report and retire by '.$by->format('j M'),
                    'soon' => 'report and retire by '.$by->format('D j M'),
                    'today' => 'report and retirement due today',
                    'overdue' => 'retirement overdue since '.$by->format('j M'),
                };
            }
            if ($t->retirementOverdue() && $t->status === TravelStatus::Advanced) {
                $overdue[] = $t->number;
            }
        }

        foreach ($finance as $id) {
            if ($toPay) {
                $lines[$id]['pay'] = $toPay;
            }
            if ($toCheck) {
                $lines[$id]['check'] = $toCheck;
            }
            if ($overdue && today()->isMonday()) {
                $lines[$id]['overdue'] = count($overdue);
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['decide']) ? $l['decide'].' travel request(s) waiting for you to recommend or approve' : null,
                isset($l['retire']) ? implode('; ', $l['retire']) : null,
                isset($l['pay']) ? 'Advances to pay before departure: '.implode(', ', $l['pay']) : null,
                isset($l['check']) ? $l['check'].' retirement(s) to check' : null,
                isset($l['overdue']) ? $l['overdue'].' advance(s) not retired in time' : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['decide']) => ['travel.index', ['status' => 'decide']],
                isset($l['retire']) => ['travel.index', ['status' => 'mine']],
                isset($l['pay']) => ['travel.index', ['status' => 'advance']],
                isset($l['check']) => ['travel.index', ['status' => 'retiring']],
                default => ['travel.index', ['status' => 'overdue']],
            };
            $user->notify(new OfficeNotice('Travel: action due', implode('. ', $parts).'.', $route, $params, 'Travel'));
            $sent++;
        }
        $this->info("Sent {$sent} travel reminder(s).");

        return self::SUCCESS;
    }
}
