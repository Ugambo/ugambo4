<?php

namespace App\Console\Commands;

use App\Enums\ServiceCategory;
use App\Models\ServiceCase;
use App\Models\TinRegistration;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\TaxpayerServiceAccess;
use Illuminate\Console\Command;

/**
 * Working days: tells whoever has a service desk case that is due today or overdue; the managers
 * of overdue cases and complaints; and the desk where a registration was received of those not
 * registered on TMS within the days allowed. One notice per person.
 */
class TaxpayerServiceReminders extends Command
{
    protected $signature = 'taxpayerservice:reminders';

    protected $description = 'Remind staff of taxpayer cases due or overdue, managers of overdue cases and complaints, the desk of registrations overdue';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        $managers = TaxpayerServiceAccess::managers();

        foreach (ServiceCase::open()->where('due_on', '<=', today()->toDateString())->get() as $case) {
            $label = $case->number.' ('.($case->due_on->lt(today()) ? 'overdue since '.$case->due_on->format('j M') : 'due today').')';
            if ($case->assigned_to) {
                $lines[$case->assigned_to]['mine'][] = $label;
            }
            if ($case->due_on->lt(today())) {
                foreach ($managers as $m) {
                    $lines[$m->id]['overdue'] = ($lines[$m->id]['overdue'] ?? 0) + 1;
                    if ($case->category === ServiceCategory::Complaint) {
                        $lines[$m->id]['complaints'] = ($lines[$m->id]['complaints'] ?? 0) + 1;
                    }
                }
            }
        }

        $hqPeople = null;
        foreach (TinRegistration::open()->get() as $reg) {
            if (! $reg->isOverdue()) {
                continue;
            }
            $people = $reg->revenue_centre_id
                ? TaxpayerServiceAccess::peopleAt($reg->revenue_centre_id)
                : ($hqPeople ??= User::active()->get()->filter(fn (User $u) => TaxpayerServiceAccess::isHqOfficer($u)));
            foreach ($people as $u) {
                $lines[$u->id]['tin'][] = $reg->name;
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['mine']) ? 'Taxpayer cases with you: '.implode(', ', array_unique($l['mine'])) : null,
                isset($l['overdue']) ? $l['overdue'].' case(s) past their due date'.(isset($l['complaints']) ? ', '.$l['complaints'].' of them complaints' : '') : null,
                isset($l['tin']) ? 'Registrations not yet done on TMS: '.implode(', ', array_unique($l['tin'])) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['mine']) => ['taxpayer-service.cases.index', ['status' => 'mine']],
                isset($l['overdue']) => ['taxpayer-service.cases.index', ['status' => 'overdue']],
                default => ['taxpayer-service.registrations.index', []],
            };
            $user->notify(new OfficeNotice('Taxpayer service: action due', implode('. ', $parts).'.', $route, $params, 'Taxpayer Service'));
            $sent++;
        }
        $this->info("Sent {$sent} taxpayer service reminder(s).");

        return self::SUCCESS;
    }
}
