<?php

namespace App\Console\Commands;

use App\Models\OfficeFile;
use App\Notifications\OfficeNotice;
use Illuminate\Console\Command;

/** Daily: reminds whoever holds a file past its return date, and its custodian. */
class FileOverdueReminders extends Command
{
    protected $signature = 'files:overdue-reminders';

    protected $description = 'Remind holders (and custodians) of files kept past their return date';

    public function handle(): int
    {
        $sent = 0;
        OfficeFile::overdue()->with('holder', 'custodian')->chunkById(200, function ($files) use (&$sent) {
            foreach ($files as $file) {
                $days = (int) $file->due_back_on->diffInDays(today());
                if ($file->holder?->is_active) {
                    $file->holder->notify(new OfficeNotice('Please return a file',
                        "{$file->file_number} ({$file->title}) was due back on {$file->due_back_on->format('j M Y')} ({$days} day(s) ago).",
                        'files.show', ['file' => $file->id], $file->file_number));
                    $sent++;
                }
                // The custodian hears on the first day and then weekly, not every day
                if ($file->custodian?->is_active && ($days === 1 || $days % 7 === 0)) {
                    $file->custodian->notify(new OfficeNotice('File not yet returned',
                        "{$file->file_number} is still with {$file->holder?->name}, due back {$file->due_back_on->format('j M Y')}.",
                        'files.show', ['file' => $file->id], $file->file_number));
                }
            }
        });
        $this->info("Reminded {$sent} holder(s) of overdue files.");

        return self::SUCCESS;
    }
}
