<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Services\System\BackupService;
use App\Services\System\SystemHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SystemPagesTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().'/eoffice-system-test-'.uniqid();
        File::ensureDirectoryExists($this->storage.'/app/backups');
        File::ensureDirectoryExists($this->storage.'/framework/views');
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_only_settings_administrators_reach_backups_and_health(): void
    {
        $staff = $this->userOfRank(Rank::Staff);
        $this->actingAs($staff)->get(route('admin.backups.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.health'))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.backups.store'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.backups.index'))->assertOk()->assertSee('No backups yet')->assertSee('not encrypted');
    }

    public function test_back_up_now_asks_the_scheduler_and_is_recorded(): void
    {
        $admin = $this->admin(['name' => 'Ict Admin']);
        $this->actingAs($admin)->post(route('admin.backups.store'))->assertRedirect()->assertSessionHas('status');
        $this->assertSame('Ict Admin', BackupService::requested()['by']);
        $this->actingAs($admin)->get(route('admin.backups.index'))->assertSee('asked for by Ict Admin')->assertDontSee('Back up now</button>', false);
        $this->actingAs($admin)->post(route('admin.backups.store'))->assertSessionHas('warning');
        $this->assertSame(1, Activity::where('event', 'backup_requested')->count());

        $this->assertNotNull(BackupService::takeRequest());
        $this->assertNull(BackupService::requested(), 'taken by the scheduler');
    }

    public function test_downloading_a_backup_needs_the_password_and_is_logged(): void
    {
        $name = BackupService::PREFIX.'2026-12-01-013000.zip';
        file_put_contents(BackupService::directory().'/'.$name, 'zipdata');
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.backups.download', $name))->assertRedirect(route('password.confirm'));
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('admin.backups.download', $name))->assertOk()->assertDownload($name);
        $this->assertSame(1, Activity::where('event', 'backup_downloaded')->count());

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/admin/backups/'.BackupService::PREFIX.'2026-12-02-013000.zip')->assertNotFound();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/admin/backups/..%2F..%2F.env')->assertNotFound();
    }

    public function test_the_health_page_and_command_report_the_checks(): void
    {
        $this->actingAs($this->admin())->get(route('admin.health'))->assertOk()
            ->assertSee('Scheduler (cron)')->assertSee('Has never run')->assertSee('Super Admins');

        Cache::put('eoffice:scheduler_heartbeat', now()->timestamp);
        $checks = collect(app(SystemHealth::class)->checks())->keyBy('name');
        $this->assertSame('ok', $checks['Scheduler (cron)']['status']);
        $this->assertSame('warn', $checks['Super Admins']['status'], 'one Super Admin is not enough');
        $this->assertSame('warn', $checks['Last backup']['status']);

        file_put_contents(BackupService::directory().'/status.json', json_encode(['ok' => false, 'at' => now()->toIso8601String(), 'error' => 'disk full']));
        $this->assertSame('fail', collect(app(SystemHealth::class)->checks())->keyBy('name')['Last backup']['status']);
        $this->artisan('eoffice:check')->expectsOutputToContain('disk full')->assertExitCode(1);
    }
}
