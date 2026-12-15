<?php

namespace App\Console\Commands;

use App\Models\RemittanceSchedule;
use App\Notifications\OfficeNotice;
use App\Services\Revenue\RemittanceService;
use App\Support\RemittanceAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Weekdays: once a month's collections are past the day they are due in the State account, Revenue Accounting
 * is reminded of what is not paid in or of the schedule not yet sent (the day after, then on Mondays). A
 * schedule waiting to be certified is put to the Director the same way.
 */
class RemittanceReminders extends Command
{
    protected $signature = 'revenue:remittance-reminders';

    protected $description = 'Remind Revenue Accounting of collections not paid into the State account and schedules not sent';

    public function handle(RemittanceService $service): int
    {
        $sent = 0;
        foreach ($service->overdue() as $o) {
            $due = RemittanceSchedule::dueDate($o['year'], $o['month']);
            if (! today()->isMonday() && ! today()->isSameDay($due->addDay())) {
                continue;
            }
            $key = sprintf('%04d-%02d', $o['year'], $o['month']);
            $short = round($o['collected'] - $o['remitted'], 2);
            $what = ($short > 0.004 ? '₦'.number_format($short, 2).' collected is not yet paid into the State account' : 'the collections are paid in')
                .'; the schedule is '.($o['schedule'] ? mb_strtolower($o['schedule']->statusLabel()) : 'not prepared').'.';
            $officers = RemittanceAccess::officers();
            Notification::send($officers, new OfficeNotice('Remittance overdue: '.$o['label'],
                'Due by '.$due->format('j F Y').': '.$what, 'revenue.remittances.index', ['month' => $key], 'State account'));
            $sent += $officers->count();
            $certifier = RemittanceAccess::certifier();
            if ($o['schedule']?->status === 'draft' && $certifier && ! $officers->contains('id', $certifier->id)) {
                $certifier->notify(new OfficeNotice('Remittance schedule to certify: '.$o['label'], 'The schedule for '.$o['label'].' is waiting for your certificate.',
                    'revenue.remittances.index', ['month' => $key], $o['schedule']->reference));
                $sent++;
            }
        }
        $this->info("Sent {$sent} remittance reminder(s).");

        return self::SUCCESS;
    }
}
