<?php

namespace App\Console\Commands;

use App\Services\Revenue\ReturnService;
use Illuminate\Console\Command;

/** Daily, once last month's return is past its due date: reminds each office that has not sent it. */
class RevenueLateReminders extends Command
{
    protected $signature = 'revenue:late-reminders';

    protected $description = 'Remind Area Revenue Controllers (and Directors) whose monthly collection return is overdue';

    public function handle(ReturnService $returns): int
    {
        $count = $returns->remindLate();
        $this->info("Reminded {$count} office(s) of an overdue collection return.");

        return self::SUCCESS;
    }
}
