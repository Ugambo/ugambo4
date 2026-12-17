<?php

namespace Tests\Feature\Landing;

use App\Enums\Rank;
use App\Models\Broadcast;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\LeadershipProfile;
use App\Models\OnlineService;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Password;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_see_the_landing_page_with_the_online_services(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Staff login')
            ->assertSee('Revenue Portal')
            ->assertSee('https://efiling.irs.kt.gov.ng/', false)
            ->assertSee('data-tax-assistant', false)
            ->assertSee(Setting::get('org_name'));
    }

    public function test_the_landing_page_can_be_turned_off(): void
    {
        Setting::put('landing_enabled', '0');
        $this->get('/')->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_signed_in_staff_get_a_link_to_their_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('My dashboard');
    }

    public function test_tax_assistance_and_structure_can_be_hidden(): void
    {
        Setting::put('landing_tax_assistance', '0');
        Setting::put('landing_show_structure', '0');
        $this->get('/')->assertOk()->assertDontSee('data-tax-assistant', false)->assertDontSee('id="structure"', false);
    }

    public function test_only_published_leaders_are_shown(): void
    {
        LeadershipProfile::create(['slot' => 'chairman', 'full_name' => 'Dr. Amina Bello Test', 'is_published' => true, 'message' => 'Welcome to our service.']);
        LeadershipProfile::create(['slot' => 'governor', 'full_name' => 'Hidden Governor Name', 'is_published' => false]);

        $this->get('/')->assertOk()
            ->assertSee('Dr. Amina Bello Test')->assertSee('Welcome to our service.')->assertSee('Office of the Executive Chairman')
            ->assertDontSee('Hidden Governor Name');
    }

    public function test_admin_enters_a_leader_with_a_private_photo(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $ed = ExecutiveDirectorate::create(['name' => 'Corporate Service Directorate', 'abbreviation' => 'CSD', 'is_active' => true]);
        $slot = LeadershipProfile::edSlot($ed);

        $this->actingAs($admin)->get(route('admin.leadership.index'))->assertOk()->assertSee('Executive Director, Corporate Service');
        $this->actingAs($admin)->put(route('admin.leadership.update', $slot), [
            'full_name' => 'Musa Garba Test', 'short_profile' => 'Twenty years in revenue.', 'is_published' => '1',
            'photo' => UploadedFile::fake()->image('ed.jpg', 400, 500),
        ])->assertRedirect(route('admin.leadership.index'));

        $profile = LeadershipProfile::where('slot', $slot)->firstOrFail();
        $this->assertSame($ed->id, $profile->executive_directorate_id);
        $this->assertStringStartsWith('branding/leadership/', $profile->photo_path);
        Storage::disk('local')->assertExists($profile->photo_path);

        auth()->logout();
        $this->get('/')->assertSee('Musa Garba Test')->assertSee('Executive Directors')->assertSee('Read full profile');
        $this->get(route('branding.leader', $slot))->assertOk();

        $profile->update(['is_published' => false]);
        $this->get(route('branding.leader', $slot))->assertNotFound();
    }

    public function test_unknown_leadership_slots_are_refused(): void
    {
        $this->actingAs($this->admin())->get(route('admin.leadership.edit', 'ed-999'))->assertNotFound();
        $this->actingAs($this->admin())->get(route('admin.leadership.edit', 'deputy'))->assertNotFound();
    }

    public function test_staff_without_the_settings_permission_cannot_edit_the_landing_page(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($staff)->get(route('admin.leadership.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.online-services.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.broadcasts.index'))->assertForbidden();
    }

    public function test_admin_manages_online_services(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.online-services.index'))->assertOk()->assertSee('Revenue Portal');

        $this->actingAs($admin)->post(route('admin.online-services.store'), [
            'name' => 'Land Use Charge', 'url' => 'https://luc.example.test/', 'icon' => 'building', 'sort_order' => 90, 'is_active' => '1',
        ])->assertRedirect(route('admin.online-services.index'));
        $this->assertDatabaseHas('online_services', ['name' => 'Land Use Charge', 'key' => null, 'show_in_footer' => false]);

        // A purpose already used by another service is refused; addresses must be web addresses
        $this->actingAs($admin)->post(route('admin.online-services.store'), [
            'name' => 'Second revenue', 'url' => 'javascript:alert(1)', 'icon' => 'building', 'sort_order' => 5, 'key' => 'revenue',
        ])->assertSessionHasErrors(['key', 'url']);

        $service = OnlineService::where('key', 'cmr')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.online-services.update', $service), [
            'name' => 'CMR', 'url' => $service->url, 'icon' => 'shield', 'sort_order' => 40, 'key' => 'cmr',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($service->fresh()->is_active);
        auth()->logout();
        $this->get('/')->assertDontSee('cmr.irs.kt.gov.ng');
    }

    public function test_broadcast_goes_to_the_chosen_group_only(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $ed = ExecutiveDirectorate::create(['name' => 'Revenue Operations Directorate', 'abbreviation' => 'ROD', 'is_active' => true]);
        $dept = Directorate::create(['name' => 'Personal Income Tax', 'abbreviation' => 'PIT', 'executive_directorate_id' => $ed->id, 'is_active' => true]);
        $other = Directorate::create(['name' => 'Human Resources', 'abbreviation' => 'HRM', 'is_active' => true]);
        $in = User::factory()->create(['directorate_id' => $dept->id]);
        $out = User::factory()->create(['directorate_id' => $other->id]);
        $inactive = User::factory()->create(['directorate_id' => $dept->id, 'is_active' => false]);

        $this->actingAs($admin)->get(route('admin.broadcasts.index'))->assertOk();
        $this->actingAs($admin)->post(route('admin.broadcasts.store'), [
            'title' => 'Server maintenance', 'message' => 'The e-Office will be down on Saturday.', 'audience' => 'executive_directorate', 'executive_directorate_id' => $ed->id,
        ])->assertRedirect(route('admin.broadcasts.index'));

        Notification::assertSentTo($in, OfficeNotice::class, fn ($n) => $n->headline === 'Server maintenance');
        Notification::assertNotSentTo($out, OfficeNotice::class);
        Notification::assertNotSentTo($inactive, OfficeNotice::class);
        $this->assertDatabaseHas('broadcasts', ['title' => 'Server maintenance', 'recipients' => 1, 'audience_label' => 'Revenue Operations Directorate']);

        $this->actingAs($admin)->post(route('admin.broadcasts.store'), ['title' => 'x', 'message' => 'y', 'audience' => 'rank'])->assertSessionHasErrors('rank');
        $this->actingAs($admin)->post(route('admin.broadcasts.store'), ['title' => 'To all', 'message' => 'Hello', 'audience' => 'all'])->assertSessionHasNoErrors();
        Notification::assertSentTo($out, OfficeNotice::class);
        $this->assertSame(2, Broadcast::count());
    }

    public function test_broadcast_to_a_rank(): void
    {
        Notification::fake();
        $director = $this->userOfRank(Rank::Director);
        $staff = $this->userOfRank(Rank::Staff);
        $this->actingAs($this->admin())->post(route('admin.broadcasts.store'), ['title' => 'Directors meeting', 'message' => 'Monday 10am', 'audience' => 'rank', 'rank' => 'director'])
            ->assertSessionHasNoErrors();
        Notification::assertSentTo($director, OfficeNotice::class);
        Notification::assertNotSentTo($staff, OfficeNotice::class);
    }

    public function test_password_length_and_sign_in_limits_follow_settings(): void
    {
        $this->assertTrue(Validator::make(['p' => 'Abcdefg1'], ['p' => Password::rule()])->passes());
        Setting::put('password_min_length', 12);
        $this->assertFalse(Validator::make(['p' => 'Abcdefg1'], ['p' => Password::rule()])->passes());
        $this->assertTrue(Validator::make(['p' => 'Abcdefghijk1'], ['p' => Password::rule()])->passes());
        $this->assertSame(12, strlen(Password::generate(10)));

        Setting::put('login_max_attempts', 3);
        $user = User::factory()->create();
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', ['login' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors();
        }
        $this->post('/login', ['login' => $user->email, 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_landing_pictures_are_uploaded_under_settings(): void
    {
        Storage::fake('local');
        $values = [];
        foreach (array_keys(Setting::definitions()) as $key) {
            $values[$key] = Setting::get($key);
        }
        $this->actingAs($this->admin())->put(route('admin.settings.update'), array_merge($values, [
            'state_name' => 'Katsina State Government',
            'landing_hero' => UploadedFile::fake()->image('hero.jpg', 1600, 700),
            'government_logo' => UploadedFile::fake()->image('gov.png', 200, 200),
        ]))->assertSessionHasNoErrors();

        $this->assertStringStartsWith('branding/landing_hero-', Setting::get('landing_hero_path'));
        auth()->logout();
        $this->get(route('branding.hero'))->assertOk();
        $this->get(route('branding.government-logo'))->assertOk();
        $this->get(route('branding.login-background'))->assertNotFound();
        $this->get('/')->assertSee(route('branding.hero'), false);
    }
}
