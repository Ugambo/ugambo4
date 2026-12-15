<?php

namespace App\Console\Commands;

use App\Enums\DisposalStatus;
use App\Models\Disposal;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Records\RetentionService;
use App\Support\HrAccess;
use App\Support\Roles;
use Illuminate\Console\Command;

/**
 * Mondays. Tells Registry (file managers) how many closed files have reached
 * the end of their retention period and how many approved disposals are
 * still to be carried out; tells the Executive Chairman of disposal lists
 * waiting for approval for a week or more.
 */
class RecordsReminders extends Command
{
    protected $signature = 'records:reminders {--force : Run on any day, not only Mondays}';

    protected $description = 'Weekly reminders about files due under the retention rules and disposals waiting';

    public function handle(RetentionService $retention): int
    {
        if (! today()->isMonday() && ! $this->option('force')) {
            return self::SUCCESS;
        }
        $due = $retention->dueQuery(false)->count();
        $toDestroy = Disposal::where('status', DisposalStatus::Approved->value)->count();
        $sent = 0;

        if ($due || $toDestroy) {
            $lines = array_filter([
                $due ? "{$due} closed file(s) have reached the end of their retention period: archive, review or list them for disposal." : null,
                $toDestroy ? "{$toDestroy} approved disposal list(s) are still to be carried out and recorded." : null,
            ]);
            foreach (User::active()->permission(Roles::MANAGE_FILES)->get() as $officer) {
                $officer->notify(new OfficeNotice('Records: retention and disposal', implode(' ', $lines), 'records.retention.index'));
                $sent++;
            }
        }

        $waiting = Disposal::where('status', DisposalStatus::Proposed->value)->where('proposed_at', '<=', now()->subWeek())->count();
        if ($waiting && ($ec = HrAccess::chairman())) {
            $ec->notify(new OfficeNotice('Disposal lists waiting for you', "{$waiting} list(s) of files proposed for destruction have waited a week or more for your approval.", 'records.disposals.index'));
            $sent++;
        }

        $this->info("Sent {$sent} notice(s).");

        return self::SUCCESS;
    }
}
