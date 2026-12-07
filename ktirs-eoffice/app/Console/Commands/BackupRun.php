<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\System\BackupService;
use App\Support\Roles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Number;

/** Backs up the database and stored files (nightly). On failure the Super Admins are told. */
class BackupRun extends Command
{
    protected $signature = 'eoffice:backup {--note= : A note kept in the backup}';

    protected $description = 'Back up the database and stored files to storage/app/backups';

    public function handle(BackupService $backups): int
    {
        try {
            $r = $backups->run($this->option('note'));
        } catch (\Throwable $e) {
            report($e);
            $this->error('Backup failed: '.$e->getMessage());
            $admins = User::active()->role(Roles::SUPER_ADMIN)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new OfficeNotice('Backup failed', $e->getMessage(), 'admin.backups.index', [], 'System'));
            }

            return self::FAILURE;
        }
        activity('admin')->event('backup')->withProperties($r)->log('Backup made: '.$r['name']);
        $this->info("Backup {$r['name']}: {$r['tables']} tables, {$r['files']} files, ".Number::fileSize($r['size'], 1)." in {$r['seconds']}s.");

        return self::SUCCESS;
    }
}
