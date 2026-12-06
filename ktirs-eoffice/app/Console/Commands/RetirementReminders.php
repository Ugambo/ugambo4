<?php

namespace App\Console\Commands;

use App\Http\Controllers\Hr\HrController;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\HrNotice;
use App\Support\Roles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Monthly notice to HR of staff whose statutory retirement falls in the next six months. */
class RetirementReminders extends Command
{
    protected $signature = 'hr:retirement-reminders {--months=6}';

    protected $description = 'Remind HR of staff due to retire soon';

    public function handle(): int
    {
        $months = (int) $this->option('months');
        $due = app(HrController::class)->retirements(StaffRecord::query(), $months);
        $hr = User::active()->permission(Roles::MANAGE_STAFF)->get();

        if ($due->isNotEmpty() && $hr->isNotEmpty()) {
            Notification::send($hr, new HrNotice(
                $due->count().' staff due to retire within '.$months.' months',
                $due->take(5)->map(fn ($r) => $r->displayName().' ('.$r->retirementDate()->format('j M Y').')')->join(', ').($due->count() > 5 ? ' …' : ''),
                'hr.reports.retirements',
                ['months' => $months <= 6 ? 6 : 12],
            ));
        }
        $this->info($due->count().' due; '.$hr->count().' HR officer(s) notified.');

        return self::SUCCESS;
    }
}
