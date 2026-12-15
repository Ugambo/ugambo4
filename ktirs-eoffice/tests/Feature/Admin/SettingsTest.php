<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function values(array $overrides = []): array
    {
        $values = [];
        foreach (array_keys(Setting::definitions()) as $key) {
            $values[$key] = Setting::get($key);
        }

        return array_merge($values, $overrides);
    }

    public function test_defaults_come_from_config(): void
    {
        $this->assertSame(3, (int) Setting::get('sla_working_days'));
        $this->assertSame(10, (int) Setting::get('max_upload_mb'));
        $this->assertSame('KTIRS/{DIR}/{TYPE}/{YEAR}/{SEQ}', Setting::get('reference_format'));
    }

    public function test_admin_can_change_settings(): void
    {
        $this->actingAs($this->admin())->put(route('admin.settings.update'), $this->values([
            'sla_working_days' => 5, 'allowed_extensions' => 'PDF, png ,docx', 'org_phone' => '+234 800 000 0000',
        ]))->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('5', Setting::get('sla_working_days'));
        $this->assertSame('pdf,png,docx', Setting::get('allowed_extensions'));
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admin', 'subject_type' => Setting::class]);
    }

    public function test_reference_format_must_include_running_number(): void
    {
        $this->actingAs($this->admin())->put(route('admin.settings.update'), $this->values(['reference_format' => 'KTIRS/{DIR}/{YEAR}']))
            ->assertSessionHasErrors('reference_format');
    }

    public function test_logo_and_stamp_are_stored_privately_with_random_names(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->values([
            'logo' => UploadedFile::fake()->image('my logo.png', 200, 200),
            'stamp' => UploadedFile::fake()->image('stamp.png', 200, 200),
        ]))->assertSessionHasNoErrors();

        $logo = Setting::get('logo_path');
        $this->assertStringStartsWith('branding/logo-', $logo);
        $this->assertStringNotContainsString('my logo', $logo);
        Storage::disk('local')->assertExists($logo);

        $this->get(route('branding.logo'))->assertOk();
        $this->actingAs($admin)->get(route('admin.settings.stamp'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('admin.settings.stamp'))->assertForbidden();
    }

    public function test_id_card_design_settings_and_signature(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->values(['id_card_primary' => 'blue']))->assertSessionHasErrors('id_card_primary');
        $this->actingAs($admin)->put(route('admin.settings.update'), $this->values([
            'id_card_primary' => '#0A7A3B', 'id_card_signatory_name' => 'Alhaji Sample Signatory',
            'id_card_signature' => UploadedFile::fake()->image('signature.png', 300, 100),
        ]))->assertSessionHasNoErrors();

        $this->assertSame('#0A7A3B', Setting::get('id_card_primary'));
        $path = Setting::get('id_card_signature_path');
        $this->assertStringStartsWith('branding/id_card_signature-', $path);
        Storage::disk('local')->assertExists($path);
        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertSee('ID card design')->assertSee('Signature on ID cards');
        $this->actingAs($admin)->get(route('admin.settings.card-signature'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('admin.settings.card-signature'))->assertForbidden();

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->values(['remove_id_card_signature' => '1']))->assertSessionHasNoErrors();
        $this->assertNull(Setting::get('id_card_signature_path'));
        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_non_image_disguised_as_png_is_rejected(): void
    {
        $fake = UploadedFile::fake()->createWithContent('logo.png', '<?php echo "hi";');

        $this->actingAs($this->admin())->put(route('admin.settings.update'), $this->values(['logo' => $fake]))
            ->assertSessionHasErrors('logo');
    }

    public function test_idle_timeout_setting_drives_session_lifetime(): void
    {
        Setting::put('session_idle_minutes', 45);
        (new AppServiceProvider($this->app))->boot();

        $this->assertSame(45, config('session.lifetime'));
    }

    public function test_private_files_are_not_served_by_the_framework(): void
    {
        $this->assertFalse(config('filesystems.disks.local.serve'));
        $this->get('/storage/branding/anything.png')->assertNotFound();
    }
}
