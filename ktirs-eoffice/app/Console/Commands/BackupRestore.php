<?php

namespace App\Console\Commands;

use App\Services\System\BackupService;
use App\Services\System\RestoreService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Puts a backup back (database and files). Takes a safety backup first and puts the e-Office in
 * maintenance mode while it runs. Example: php artisan eoffice:restore ktirs-eoffice-2027-01-05-013000.zip
 */
class BackupRestore extends Command
{
    protected $signature = 'eoffice:restore {file : A backup in storage/app/backups, or a full path} {--force : Do not ask for confirmation} {--no-safety : Skip the safety backup}';

    protected $description = 'Restore the database and stored files from a backup';

    public function handle(RestoreService $restore): int
    {
        $file = $this->argument('file');
        $path = is_file($file) ? $file : BackupService::directory().'/'.basename($file);
        try {
            $m = $restore->inspect($path);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Made', 'Database', 'Tables', 'Files', 'Note'], [[$m['created_at'] ?? '?', $m['database'] ?? '?', $m['tables'] ?? '?', $m['files'] ?? '?', $m['note'] ?? '']]);
        $this->warn('Everything entered since this backup was made will be replaced.');
        if (! $this->option('force') && ! $this->confirm('Restore this backup now?')) {
            return self::FAILURE;
        }

        Artisan::call('down', ['--retry' => 60]);
        try {
            $r = $restore->restore($path, ! $this->option('no-safety'));
        } catch (\Throwable $e) {
            $this->error('Restore failed: '.$e->getMessage());
            $this->warn('The e-Office is still in maintenance mode. Fix the problem, or restore the safety backup, then run: php artisan up');

            return self::FAILURE;
        }
        Artisan::call('up');
        $this->info('Restored '.basename($path).": {$r['files']} files.".($r['safety'] ? " Safety backup of the state before: {$r['safety']}." : ''));

        return self::SUCCESS;
    }
}
