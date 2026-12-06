<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')->assertOk()->assertSee('Email or staff ID');
    }

    public function test_users_can_sign_in_with_email(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_sign_in_with_staff_id(): void
    {
        $user = User::factory()->create(['staff_id' => 'KT12345']);

        $this->post('/login', ['login' => 'KT12345', 'password' => UserFactory::PASSWORD])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_not_sign_in_with_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['login' => $user->email, 'password' => 'Wrong-password1'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_deactivated_users_can_not_sign_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertSessionHasErrors(['login' => 'This account has been deactivated. Please contact ICT.']);

        $this->assertGuest();
    }

    public function test_account_locks_for_15_minutes_after_5_failed_attempts(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => $user->email, 'password' => 'Wrong-password1']);
        }

        // Even the correct password is refused while locked
        $this->post('/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->assertTrue(Activity::where('event', 'lockout')->exists());

        // Still locked after 14 minutes
        $this->travel(14)->minutes();
        $this->post('/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD]);
        $this->assertGuest();

        // Unlocked after 15 minutes
        $this->travel(2)->minutes();
        $this->post('/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_lockout_applies_whether_email_or_staff_id_case_differs(): void
    {
        $user = User::factory()->create(['staff_id' => 'KT55555']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => $i % 2 ? 'kt55555' : 'KT55555', 'password' => 'Wrong-password1']);
        }

        $this->post('/login', ['login' => 'KT55555', 'password' => UserFactory::PASSWORD]);
        $this->assertGuest();
    }

    public function test_sign_in_and_failures_are_recorded_in_the_audit_log(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['login' => $user->email, 'password' => 'Wrong-password1']);
        $this->post('/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD]);

        $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'failed', 'subject_id' => $user->id]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'login', 'causer_id' => $user->id]);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_users_can_sign_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'logout', 'causer_id' => $user->id]);
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Intruder', 'email' => 'x@example.com', 'password' => 'Password123', 'password_confirmation' => 'Password123',
        ])->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_a_deactivated_user_is_signed_out_on_their_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/admin/users')->assertRedirect('/login');
    }

    public function test_session_cookie_is_http_only_and_idle_timeout_is_30_minutes(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame(30, (int) config('eoffice.session_idle_minutes'));
    }
}
