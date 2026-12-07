<?php

namespace App\Services\System;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Puts a backup back: the database (replaced whole) and the stored files (the current ones are moved
 * aside to storage/app/private-before-restore-…, not deleted). A safety backup of the present state is
 * taken first. Run from the command line only (php artisan eoffice:restore), with the e-Office down.
 */
class RestoreService
{
    public function __construct(private BackupService $backups) {}

    /** Reads a backup's manifest (checks the password if it is encrypted). */
    public function inspect(string $zipPath): array
    {
        $zip = $this->open($zipPath);
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (! is_array($manifest) || empty($manifest['database_file'])) {
            throw new RuntimeException('This is not a KTIRS e-Office backup (no manifest).');
        }
        if ($zip->locateName($manifest['database_file']) === false) {
            throw new RuntimeException('The backup has no database file.');
        }
        $zip->close();

        return $manifest;
    }

    /** @return array{safety: ?string, tables: int, files: int} */
    public function restore(string $zipPath, bool $safetyBackup = true): array
    {
        $manifest = $this->inspect($zipPath);
        $driver = DB::connection()->getDriverName();
        $expects = $manifest['database'] === 'sqlite' ? 'sqlite' : 'mysql';
        if (($driver === 'sqlite') !== ($expects === 'sqlite')) {
            throw new RuntimeException('The backup is of a '.$manifest['database'].' database; this e-Office uses '.$driver.'.');
        }
        $safety = $safetyBackup ? $this->backups->run('Safety backup before restoring '.basename($zipPath))['name'] : null;

        $work = storage_path('app/backups/restore-'.Str::random(8));
        File::ensureDirectoryExists($work, 0700);
        try {
            $zip = $this->open($zipPath);
            if (! $zip->extractTo($work)) {
                throw new RuntimeException('Could not unpack the backup (wrong password, or disk full?).');
            }
            $zip->close();

            $dbFile = $work.'/'.$manifest['database_file'];
            $driver === 'sqlite' ? $this->restoreSqlite($dbFile) : $this->restoreMysql($dbFile);

            $files = 0;
            if (is_dir($work.'/files')) {
                $private = storage_path('app/private');
                if (is_dir($private)) {
                    File::moveDirectory($private, storage_path('app/private-before-restore-'.now()->format('Y-m-d-His')));
                }
                File::moveDirectory($work.'/files', $private);
                $files = count(File::allFiles($private));
            }
            Artisan::call('optimize:clear');

            return ['safety' => $safety, 'tables' => (int) ($manifest['tables'] ?? 0), 'files' => $files];
        } finally {
            File::deleteDirectory($work);
        }
    }

    private function restoreSqlite(string $file): void
    {
        $target = (string) config('database.connections.sqlite.database');
        if ($target === '' || $target === ':memory:' || ! is_file($target)) {
            throw new RuntimeException('The database is not a file, so it cannot be replaced.');
        }
        DB::disconnect();
        if (! @copy($file, $target)) {
            throw new RuntimeException('Could not replace the database file '.$target.'.');
        }
        DB::reconnect();
    }

    private function restoreMysql(string $file): void
    {
        $pdo = DB::connection()->getPdo();
        $sql = (string) file_get_contents($file);
        foreach (explode(BackupService::END, $sql) as $statement) {
            // Drop the leading comment lines of the file, keep the statement
            $statement = trim(preg_replace('/^(--[^\n]*\n)+/', '', ltrim($statement)) ?? '');
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }

    private function open(string $zipPath): ZipArchive
    {
        if (! is_file($zipPath)) {
            throw new RuntimeException('No such file: '.$zipPath);
        }
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Not a readable zip file: '.$zipPath);
        }
        if ($password = (string) config('eoffice.backup_password')) {
            $zip->setPassword($password);
        }
        // An encrypted entry with no or the wrong password cannot be read
        if ($zip->getFromName('manifest.json') === false && $zip->locateName('manifest.json') !== false) {
            throw new RuntimeException('The backup is encrypted: set EOFFICE_BACKUP_PASSWORD to the password it was made with.');
        }

        return $zip;
    }
}
