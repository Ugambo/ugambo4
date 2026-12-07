<?php

namespace App\Services\System;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Backups of the e-Office: the database and every uploaded or generated file (scans, attachments,
 * signatures, signed PDFs, photos), in one zip in storage/app/backups. A password (EOFFICE_BACKUP_PASSWORD)
 * encrypts the zip with AES-256. Backups older than the days to keep are deleted; a copy can also be put in
 * a second folder (EOFFICE_BACKUP_COPY_TO, e.g. another disk). The database is written as SQL statements
 * (MySQL/MariaDB) or as the SQLite file itself, so it restores with `php artisan eoffice:restore`.
 */
class BackupService
{
    public const PREFIX = 'ktirs-eoffice-';

    /** Written after every statement of a MySQL dump (an SQL comment), so a restore can split it safely. */
    public const END = ";\n-- ;;\n";

    public static function directory(): string
    {
        return storage_path('app/backups');
    }

    /** @return array{name: string, path: string, size: int, created_at: Carbon}[] newest first */
    public static function list(): array
    {
        if (! is_dir(self::directory())) {
            return [];
        }

        return collect(File::files(self::directory()))
            ->filter(fn ($f) => str_starts_with($f->getFilename(), self::PREFIX) && $f->getExtension() === 'zip')
            ->map(fn ($f) => ['name' => $f->getFilename(), 'path' => $f->getPathname(), 'size' => $f->getSize(), 'created_at' => Carbon::createFromTimestamp($f->getMTime())])
            ->sortByDesc('created_at')->values()->all();
    }

    /** "Back up now" from the web: the scheduler runs it within a minute, outside the web request's time limit. */
    public static function request(string $by): void
    {
        File::ensureDirectoryExists(self::directory());
        file_put_contents(self::directory().'/requested.json', json_encode(['by' => $by, 'at' => now()->toIso8601String()]));
    }

    /** Whether a backup was asked for (and clears the request). */
    public static function takeRequest(): ?array
    {
        $file = self::directory().'/requested.json';
        if (! is_file($file)) {
            return null;
        }
        $r = json_decode((string) file_get_contents($file), true) ?: [];
        @unlink($file);

        return $r;
    }

    public static function requested(): ?array
    {
        $file = self::directory().'/requested.json';

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : null;
    }

    /** The last attempt (successful or not), kept beside the backups. */
    public static function status(): array
    {
        $file = self::directory().'/status.json';

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    /** @return array{name: string, size: int, files: int, tables: int, seconds: float} */
    public function run(?string $note = null): array
    {
        $started = microtime(true);
        File::ensureDirectoryExists(self::directory(), 0750);
        $this->protectDirectory();
        $name = self::PREFIX.now()->format('Y-m-d-His').'.zip';
        $path = self::directory().'/'.$name;
        $work = storage_path('app/backups/tmp-'.Str::random(8));
        File::ensureDirectoryExists($work, 0700);

        try {
            [$dbFile, $tables] = $this->dumpDatabase($work);
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create '.$path);
            }
            $password = (string) config('eoffice.backup_password');
            $add = function (string $file, string $entry) use ($zip, $password) {
                $zip->addFile($file, $entry);
                // PDFs, photos and archives are compressed already: store them as they are (much faster)
                if (in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'docx', 'xlsx', 'pptx'], true)) {
                    $zip->setCompressionName($entry, ZipArchive::CM_STORE);
                }
                if ($password !== '') {
                    $zip->setEncryptionName($entry, ZipArchive::EM_AES_256, $password);
                }
            };
            $add($dbFile, basename($dbFile));
            $files = 0;
            $root = storage_path('app/private');
            if (is_dir($root)) {
                foreach (File::allFiles($root) as $f) {
                    $add($f->getPathname(), 'files/'.str_replace('\\', '/', $f->getRelativePathname()));
                    $files++;
                }
            }
            $manifest = [
                'app' => config('app.name'), 'created_at' => now()->toIso8601String(), 'database' => config('database.default'),
                'database_file' => basename($dbFile), 'tables' => $tables, 'files' => $files, 'encrypted' => $password !== '', 'note' => $note,
            ];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
            if ($password !== '') {
                $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256, $password);
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish writing the zip (disk full?).');
            }
            @chmod($path, 0640);
            $size = (int) filesize($path);
            if ($copyTo = config('eoffice.backup_copy_to')) {
                File::ensureDirectoryExists($copyTo);
                File::copy($path, rtrim($copyTo, '/').'/'.$name);
            }
            $this->prune();
            $result = ['name' => $name, 'size' => $size, 'files' => $files, 'tables' => $tables, 'seconds' => round(microtime(true) - $started, 1)];
            $this->writeStatus(['ok' => true, 'at' => now()->toIso8601String()] + $result);

            return $result;
        } catch (\Throwable $e) {
            @unlink($path);
            $this->writeStatus(['ok' => false, 'at' => now()->toIso8601String(), 'error' => Str::limit($e->getMessage(), 500)]);
            throw $e;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /** Deletes backups older than the days to keep (the newest is always kept). */
    public function prune(): int
    {
        $keep = max(1, (int) config('eoffice.backup_keep_days', 14));
        $deleted = 0;
        foreach (array_slice(self::list(), 1) as $b) {
            if ($b['created_at']->lt(now()->subDays($keep))) {
                @unlink($b['path']);
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @return array{0: string, 1: int} the dump file and the number of tables */
    private function dumpDatabase(string $work): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        if ($driver === 'sqlite') {
            $file = $work.'/database.sqlite';
            // A consistent copy even while the e-Office is in use
            $connection->statement('VACUUM INTO '.$connection->getPdo()->quote($file));
            $tables = count($connection->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"));

            return [$file, $tables];
        }
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backups support MySQL/MariaDB and SQLite, not '.$driver.'.');
        }

        return $this->dumpMysql($connection, $work.'/database.sql');
    }

    /** A plain SQL dump written by PHP, so it works on shared hosting where mysqldump cannot be run. */
    private function dumpMysql($connection, string $file): array
    {
        $pdo = $connection->getPdo();
        $buffered = $pdo->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $out = fopen($file, 'w');
        fwrite($out, "-- KTIRS e-Office database backup\n-- ".now()->toDateTimeString()."\nSET NAMES utf8mb4".self::END.'SET FOREIGN_KEY_CHECKS = 0'.self::END."\n");
        $tables = array_map(fn ($r) => array_values((array) $r)[0], $connection->select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));
        foreach ($tables as $table) {
            $create = array_values((array) $connection->selectOne('SHOW CREATE TABLE `'.$table.'`'))[1];
            fwrite($out, "DROP TABLE IF EXISTS `{$table}`".self::END.$create.self::END."\n");
            // Row by row, so a large table (the audit log) does not have to fit in memory
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            $stmt = $pdo->query('SELECT * FROM `'.$table.'`', \PDO::FETCH_ASSOC);
            $batch = [];
            $columns = null;
            foreach ($stmt as $row) {
                $columns ??= '(`'.implode('`, `', array_keys($row)).'`)';
                $batch[] = '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                if (count($batch) >= 200) {
                    fwrite($out, "INSERT INTO `{$table}` {$columns} VALUES\n".implode(",\n", $batch).self::END);
                    $batch = [];
                }
            }
            $stmt->closeCursor();
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
            if ($batch) {
                fwrite($out, "INSERT INTO `{$table}` {$columns} VALUES\n".implode(",\n", $batch).self::END);
            }
            fwrite($out, "\n");
        }
        fwrite($out, 'SET FOREIGN_KEY_CHECKS = 1'.self::END);
        fclose($out);

        return [$file, count($tables)];
    }

    private function writeStatus(array $status): void
    {
        File::ensureDirectoryExists(self::directory());
        file_put_contents(self::directory().'/status.json', json_encode($status, JSON_PRETTY_PRINT));
    }

    /** storage/ is outside the web root on a correct install; this stops listing if it is not. */
    private function protectDirectory(): void
    {
        $htaccess = self::directory().'/.htaccess';
        if (! is_file($htaccess)) {
            file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }
    }
}
