<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\System\BackupService;
use App\Services\System\RestoreService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    /**
     * Backups run VACUUM INTO, which cannot run inside a transaction, so these tests do not use
     * RefreshDatabase: each test gets its own fresh in-memory database and migrates it here. On MySQL
     * (the suite run against a real server) each test starts from migrate:fresh, and the tests after
     * this class migrate afresh too, since nothing here is rolled back.
     */
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan(DB::connection()->getDriverName() === 'sqlite' ? 'migrate' : 'migrate:fresh', ['--force' => true]);
        // Never touch the real storage folder
        $this->storage = sys_get_temp_dir().'/eoffice-backup-test-'.uniqid();
        foreach (['app/private/scans', 'framework/views', 'framework/cache/data', 'logs'] as $d) {
            File::ensureDirectoryExists($this->storage.'/'.$d);
        }
        $this->app->useStoragePath($this->storage);
        file_put_contents($this->storage.'/app/private/scans/letter.pdf', '%PDF-1.4 test');
        file_put_contents($this->storage.'/app/private/notes.txt', 'hello');
        config(['eoffice.backup_password' => null, 'eoffice.backup_copy_to' => null, 'eoffice.backup_keep_days' => 14]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_a_backup_holds_the_database_and_the_files(): void
    {
        User::factory()->create(['name' => 'Kept Person']);
        $result = app(BackupService::class)->run('test');

        $this->assertFileExists(BackupService::directory().'/'.$result['name']);
        $this->assertSame(2, $result['files']);
        $this->assertGreaterThan(50, $result['tables']);
        $zip = new ZipArchive;
        $zip->open(BackupService::directory().'/'.$result['name']);
        $this->assertSame('%PDF-1.4 test', $zip->getFromName('files/scans/letter.pdf'));
        $this->assertNotFalse($zip->locateName(DB::connection()->getDriverName() === 'sqlite' ? 'database.sqlite' : 'database.sql'));
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame('test', $manifest['note']);
        $this->assertFalse($manifest['encrypted']);
        $zip->close();

        $this->assertTrue(BackupService::status()['ok']);
        $this->assertFileExists(BackupService::directory().'/.htaccess');
        $this->assertSame('test', app(RestoreService::class)->inspect(BackupService::list()[0]['path'])['note']);
    }

    public function test_an_encrypted_backup_needs_its_password(): void
    {
        config(['eoffice.backup_password' => 'Correct-Horse-9']);
        $path = BackupService::directory().'/'.app(BackupService::class)->run()['name'];

        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertFalse($zip->getFromName('files/notes.txt'), 'unreadable without the password');
        $zip->close();
        $this->assertTrue(app(RestoreService::class)->inspect($path)['encrypted']);

        config(['eoffice.backup_password' => 'Wrong-password-1']);
        $this->expectException(RuntimeException::class);
        app(RestoreService::class)->inspect($path);
    }

    public function test_old_backups_are_deleted_but_the_newest_is_always_kept(): void
    {
        File::ensureDirectoryExists(BackupService::directory());
        $old = BackupService::directory().'/'.BackupService::PREFIX.'2026-01-01-013000.zip';
        $older = BackupService::directory().'/'.BackupService::PREFIX.'2025-12-31-013000.zip';
        file_put_contents($old, 'x');
        file_put_contents($older, 'x');
        touch($old, now()->subDays(20)->timestamp);
        touch($older, now()->subDays(21)->timestamp);

        $this->assertSame(1, app(BackupService::class)->prune(), 'the newest is kept even when old');
        $this->assertFileExists($old);

        app(BackupService::class)->run();
        $this->assertFileDoesNotExist($old);
        $this->assertCount(1, BackupService::list());
    }

    public function test_a_copy_can_go_to_a_second_folder(): void
    {
        config(['eoffice.backup_copy_to' => $this->storage.'/offsite']);
        $name = app(BackupService::class)->run()['name'];
        $this->assertFileExists($this->storage.'/offsite/'.$name);
    }

    public function test_a_restore_puts_back_the_database_and_files_after_a_safety_backup(): void
    {
        // A file database, as on a real SQLite install
        $db = $this->storage.'/database.sqlite';
        touch($db);
        config(['database.connections.sqlite.database' => $db]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
        User::factory()->create(['name' => 'Before Restore']);
        $backup = BackupService::directory().'/'.app(BackupService::class)->run()['name'];

        // Things change after the backup
        User::where('name', 'Before Restore')->update(['name' => 'After Backup']);
        file_put_contents($this->storage.'/app/private/notes.txt', 'changed');
        file_put_contents($this->storage.'/app/private/new.txt', 'new');
        $this->travel(2)->seconds();

        $result = app(RestoreService::class)->restore($backup);

        $this->assertNotNull($result['safety']);
        $this->assertFileExists(BackupService::directory().'/'.$result['safety']);
        $this->assertSame(1, User::where('name', 'Before Restore')->count());
        $this->assertSame(0, User::where('name', 'After Backup')->count());
        $this->assertSame('hello', file_get_contents($this->storage.'/app/private/notes.txt'));
        $this->assertFileDoesNotExist($this->storage.'/app/private/new.txt');
        $moved = glob($this->storage.'/app/private-before-restore-*');
        $this->assertCount(1, $moved, 'the files before the restore are moved aside, not deleted');
        $this->assertSame('new', file_get_contents($moved[0].'/new.txt'));
    }

    public function test_a_backup_of_another_database_kind_is_refused(): void
    {
        $path = BackupService::directory().'/'.app(BackupService::class)->run()['name'];
        $zip = new ZipArchive;
        $zip->open($path);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $other = DB::connection()->getDriverName() === 'sqlite' ? 'mysql' : 'sqlite';
        $zip->addFromString('manifest.json', json_encode(['database' => $other] + $manifest));
        $zip->close();

        $this->expectExceptionMessage($other.' database');
        app(RestoreService::class)->restore($path, false);
    }
}
