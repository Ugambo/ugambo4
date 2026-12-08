<?php

namespace Tests\Feature\Auth;

use App\Enums\Rank;
use App\Models\User;
use App\Support\Roles;
use App\Support\TwoFactor;
use Database\Factories\UserFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function otp(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    /** A user with two-step sign-in on; returns [user, secret, recovery codes]. */
    private function userWithTwoFactor(array $attributes = []): array
    {
        $user = User::factory()->create($attributes);
        $secret = TwoFactor::newSecret();
        $codes = TwoFactor::enable($user, $secret);

        return [$user->fresh(), $secret, $codes];
    }

    public function test_a_user_sets_it_up_with_the_app_and_gets_recovery_codes_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Two-step sign-in')->assertSee('Set up');
        $this->get(route('profile.two-factor'))->assertOk()->assertSee('Install an authenticator app')->assertSee('data:image/png;base64', false);
        $secret = session('two_factor.setup_secret');
        $this->assertNotEmpty($secret);

        $this->post(route('profile.two-factor.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse(TwoFactor::isOn($user->fresh()));

        $this->post(route('profile.two-factor.store'), ['code' => $this->otp($secret)])->assertRedirect(route('profile.two-factor'))->assertSessionHas('recovery_codes');
        $user->refresh();
        $this->assertTrue(TwoFactor::isOn($user));
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNotSame($secret, $user->getRawOriginal('two_factor_secret'), 'the secret is stored encrypted');
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $codes = session('recovery_codes');
        $this->assertTrue(Hash::check($codes[0], $user->two_factor_recovery_codes[0]), 'codes are kept only as hashes');

        $this->assertNotNull($user->two_factor_last_step, 'the setup code cannot be used again to sign in');
        $this->assertFalse(TwoFactor::verify($user, $this->otp($secret)));
        $this->get(route('profile.two-factor'))->assertSee('Two-step sign-in is on')->assertSee(TwoFactor::display($codes[0]));
        $this->get(route('profile.two-factor'))->assertSee('Recovery codes left')->assertDontSee(TwoFactor::display($codes[0]));
        $this->assertSame(1, Activity::where('event', 'two_factor_on')->count());
    }

    public function test_signing_in_asks_for_the_code_after_the_password(): void
    {
        [$user, $secret] = $this->userWithTwoFactor(['staff_id' => 'KT2001']);

        $this->post('/login', ['login' => 'KT2001', 'password' => UserFactory::PASSWORD])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('authenticator app');

        $this->post(route('two-factor.challenge'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $code = $this->otp($secret);
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        // The same code cannot be used again
        $this->post(route('logout'));
        $this->post('/login', ['login' => 'KT2001', 'password' => UserFactory::PASSWORD]);
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        [$user, , $codes] = $this->userWithTwoFactor(['staff_id' => 'KT2002']);

        $this->post('/login', ['login' => 'KT2002', 'password' => UserFactory::PASSWORD]);
        $this->post(route('two-factor.challenge'), ['recovery_code' => strtolower(TwoFactor::display($codes[3]))])->assertRedirect()->assertSessionHas('warning');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(7, TwoFactor::codesLeft($user->fresh()));

        $this->post(route('logout'));
        $this->post('/login', ['login' => 'KT2002', 'password' => UserFactory::PASSWORD]);
        $this->post(route('two-factor.challenge'), ['recovery_code' => $codes[3]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
        $this->assertSame(1, Activity::where('event', 'recovery_code_used')->count());
    }

    public function test_the_password_step_expires_and_wrong_codes_lock_the_account(): void
    {
        [$user, $secret] = $this->userWithTwoFactor(['staff_id' => 'KT2003']);

        $this->post('/login', ['login' => 'KT2003', 'password' => UserFactory::PASSWORD]);
        $this->travel(6)->minutes();
        $this->post(route('two-factor.challenge'), ['code' => $this->otp($secret)])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->travelBack();

        $this->post('/login', ['login' => 'KT2003', 'password' => UserFactory::PASSWORD]);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.challenge'), ['code' => $this->otp($secret)])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(5, Activity::where('event', 'failed')->count());

        // Not you? Start again
        $this->post('/login', ['login' => 'KT2003', 'password' => UserFactory::PASSWORD]);
        $this->post(route('two-factor.cancel'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        unset($user);
    }

    public function test_the_ranks_set_and_super_admins_must_set_it_up_when_enforced(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $director = User::factory()->rank(Rank::Director)->create();
        $admin = User::factory()->create()->assignRole(Roles::SUPER_ADMIN);
        $staff = User::factory()->create();

        config(['eoffice.two_factor_enforce' => false]);
        $this->actingAs($director)->get(route('dashboard'))->assertOk();
        $this->get(route('profile.edit'))->assertSee('Required for your post on the live system');

        config(['eoffice.two_factor_enforce' => true]);
        $this->get(route('dashboard'))->assertRedirect(route('profile.two-factor'));
        $this->get(route('profile.two-factor'))->assertOk()->assertSee('Your post requires two-step sign-in');
        $this->actingAs($admin)->get(route('admin.users.index'))->assertRedirect(route('profile.two-factor'));
        $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('profile.two-factor'), 'everyone by default');
        config(['eoffice.two_factor_ranks' => ['ec', 'ed', 'director']]);
        $this->actingAs($staff)->get(route('dashboard'))->assertOk();

        // Once set up, the director gets in; turning it off means setting it up again
        $this->actingAs($director)->get(route('profile.two-factor'));
        $this->post(route('profile.two-factor.store'), ['code' => $this->otp(session('two_factor.setup_secret'))]);
        $this->get(route('dashboard'))->assertOk();
        $this->delete(route('profile.two-factor.destroy'))->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()])->delete(route('profile.two-factor.destroy'))->assertRedirect(route('profile.two-factor'));
        $this->assertFalse(TwoFactor::isOn($director->fresh()));
        $this->get(route('dashboard'))->assertRedirect(route('profile.two-factor'));
    }

    public function test_an_administrator_resets_it_for_someone_who_lost_their_phone(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        [$user] = $this->userWithTwoFactor();
        [$admin] = $this->userWithTwoFactor();
        $admin->assignRole(Roles::SUPER_ADMIN);

        $this->actingAs($admin)->get(route('admin.users.show', $user))->assertOk()->assertSee('Reset two-step sign-in');
        $this->post(route('admin.users.reset-two-factor', $admin))->assertForbidden();
        $this->post(route('admin.users.reset-two-factor', $user))->assertRedirect();
        $this->assertFalse(TwoFactor::isOn($user->fresh()));
        $this->assertSame(1, Activity::where('event', 'two_factor_reset')->count());
        $this->actingAs($user)->post(route('admin.users.reset-two-factor', $admin))->assertForbidden();

        // New recovery codes need the password again, and replace the old ones
        $this->actingAs($admin)->post(route('profile.two-factor.codes'))->assertRedirect(route('password.confirm'));
        $old = $admin->fresh()->two_factor_recovery_codes;
        $this->withSession(['auth.password_confirmed_at' => time()])->post(route('profile.two-factor.codes'))->assertSessionHas('recovery_codes');
        $this->assertNotEquals($old, $admin->fresh()->two_factor_recovery_codes);
    }
}
