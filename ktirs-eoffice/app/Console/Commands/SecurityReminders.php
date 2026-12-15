<?php

namespace App\Console\Commands;

use App\Enums\GatePassStatus;
use App\Enums\IncidentStatus;
use App\Models\GatePass;
use App\Models\KeyIssue;
use App\Models\SecurityIncident;
use App\Notifications\OfficeNotice;
use App\Support\SecurityAccess;
use Illuminate\Console\Command;

/**
 * Two runs on weekdays. In the morning: tells officers whose property is out past its return date on a gate pass,
 * and tells Security of those passes and of incidents reported but not yet assigned. In the evening (--keys), after
 * the key return time: tells each holder of a key not returned, and tells Security which keys are still out.
 */
class SecurityReminders extends Command
{
    protected $signature = 'security:reminders {--keys : The evening run: keys not returned}';

    protected $description = 'Reminders for Security: overdue gate passes and unassigned incidents, or keys not returned';

    public function handle(): int
    {
        $sent = $this->option('keys') ? $this->keys() : $this->morning();
        $this->info("Sent {$sent} notice(s).");

        return self::SUCCESS;
    }

    private function morning(): int
    {
        $sent = 0;
        $passes = GatePass::where('status', GatePassStatus::Out->value)->whereNotNull('expected_return_on')
            ->where('expected_return_on', '<', today()->toDateString())->with('requester')->get();
        foreach ($passes as $pass) {
            if ($pass->requester?->is_active) {
                $pass->requester->notify(new OfficeNotice('Property not back on time', "The items on gate pass {$pass->number} were due back on ".$pass->expected_return_on->format('j M Y').'. Bring them back, or tell Security when they will be.', 'security.passes.show', ['pass' => $pass->id], $pass->number));
                $sent++;
            }
        }
        $unassigned = SecurityIncident::where('status', IncidentStatus::Reported->value)->where('created_at', '<', now()->subDay())->count();
        $lines = array_filter([
            $passes->count() ? $passes->count().' gate pass(es) with property out past the return date.' : null,
            $unassigned ? "{$unassigned} incident(s) reported more than a day ago and not yet assigned." : null,
        ]);
        if ($lines) {
            foreach (SecurityAccess::officers() as $officer) {
                $officer->notify(new OfficeNotice('Security: waiting', implode(' ', $lines), 'security.passes.index', ['status' => 'overdue']));
                $sent++;
            }
        }

        return $sent;
    }

    private function keys(): int
    {
        $sent = 0;
        $late = KeyIssue::out()->where('due_back_at', '<', now())->with('key', 'holder')->get();
        foreach ($late->groupBy('issued_to') as $list) {
            if ($holder = $list->first()->holder) {
                $holder->notify(new OfficeNotice('Return the key', 'Please return to Security: '.$list->map(fn ($i) => $i->key?->tag.' ('.$i->key?->label.')')->implode(', ').'.', 'dashboard'));
                $sent++;
            }
        }
        if ($late->isNotEmpty()) {
            foreach (SecurityAccess::officers() as $officer) {
                $officer->notify(new OfficeNotice('Keys not returned', $late->count().' key(s) still out past the time: '.$late->map(fn ($i) => $i->key?->tag.' with '.$i->holder?->name)->implode('; ').'.', 'security.keys.index', ['show' => 'late']));
                $sent++;
            }
        }

        return $sent;
    }
}
