<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OverdueReminder;
use Illuminate\Console\Command;

class SendOverdueReminders extends Command
{
    protected $signature = 'eoffice:overdue-reminders';

    protected $description = 'Remind each holder of documents kept longer than the SLA (working days)';

    public function handle(): int
    {
        $sla = (int) Setting::get('sla_working_days', 3);
        $sent = 0;

        Document::overdue($sla)->orderBy('held_since')
            ->get()
            ->groupBy('current_holder_id')
            ->each(function ($docs, $holderId) use (&$sent) {
                $holder = User::find($holderId);
                if (! $holder?->is_active) {
                    return;
                }
                $holder->notify(new OverdueReminder($docs->map(fn (Document $d) => [
                    'id' => $d->id,
                    'reference' => $d->reference,
                    'subject' => $d->is_confidential ? 'Confidential document' : $d->subject,
                    'days' => $d->daysPending(),
                ])->values()->all()));
                $sent++;
            });

        $this->info("Overdue reminders sent to {$sent} ".($sent === 1 ? 'person' : 'people').'.');

        return self::SUCCESS;
    }
}
