<?php

namespace App\Console\Commands;

use App\Models\IctAsset;
use App\Models\IctLicence;
use App\Models\IctTicket;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Ict\TicketService;
use App\Support\IctAccess;
use App\Support\MaintenanceReminders;
use Illuminate\Console\Command;

/**
 * Working days: tells each technician of their requests due today or overdue, and the ICT managers
 * of requests overdue or not yet assigned; reminds the managers and the officer responsible of
 * licences expiring (at the notice period, then 14, 7 and 1 day before, on the day, and weekly once
 * expired); closes resolved requests the requester has not confirmed in time. One notice per person.
 */
class IctReminders extends Command
{
    protected $signature = 'ict:reminders';

    protected $description = 'Remind ICT staff of help desk requests due or overdue and of licences expiring; close resolved requests not confirmed';

    public function handle(TicketService $tickets): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $closed = $tickets->autoClose();
        MaintenanceReminders::send(IctAsset::class, IctAccess::managers(), 'ict.maintenance', 'pieces of ICT equipment');
        $lines = [];
        $managers = IctAccess::managers();

        foreach (IctTicket::open()->get() as $t) {
            $late = $t->due_on->lt(today());
            if ($t->assigned_to && $t->due_on->lte(today())) {
                $lines[$t->assigned_to]['mine'][] = $t->number.' ('.($late ? 'overdue since '.$t->due_on->format('j M') : 'due today').')';
            }
            foreach ($managers as $m) {
                if ($late) {
                    $lines[$m->id]['overdue'] = ($lines[$m->id]['overdue'] ?? 0) + 1;
                }
                if (! $t->assigned_to) {
                    $lines[$m->id]['unassigned'] = ($lines[$m->id]['unassigned'] ?? 0) + 1;
                }
            }
        }

        $notice = (int) Setting::get('ict_licence_notice_days', 30);
        foreach (IctLicence::active()->get() as $l) {
            $d = $l->daysLeft();
            if (! in_array($d, [$notice, 14, 7, 1, 0], true) && ! ($d < 0 && today()->isMonday())) {
                continue;
            }
            $label = $l->name.' ('.$l->stateLabel().')';
            foreach ($managers->pluck('id')->push($l->responsible_id)->filter()->unique() as $id) {
                $lines[$id]['licences'][] = $label;
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['mine']) ? 'Requests with you: '.implode(', ', array_unique($l['mine'])) : null,
                isset($l['overdue']) ? $l['overdue'].' request(s) past their due date' : null,
                isset($l['unassigned']) ? $l['unassigned'].' open request(s) not yet assigned' : null,
                isset($l['licences']) ? 'Licences to renew: '.implode(', ', array_unique($l['licences'])) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['mine']) => ['ict.tickets.index', ['status' => 'mine']],
                isset($l['overdue']) => ['ict.tickets.index', ['status' => 'overdue']],
                isset($l['unassigned']) => ['ict.tickets.index', ['status' => 'unassigned']],
                default => ['ict.licences.index', []],
            };
            $user->notify(new OfficeNotice('ICT: action due', implode('. ', $parts).'.', $route, $params, 'ICT'));
            $sent++;
        }
        $this->info("Sent {$sent} ICT reminder(s); closed {$closed} resolved request(s) not confirmed.");

        return self::SUCCESS;
    }
}
