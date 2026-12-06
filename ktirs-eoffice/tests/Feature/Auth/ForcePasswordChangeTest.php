<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ForcePasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_temporary_password_is_forced_to_change_it(): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('password.force'));
        $this->actingAs($user)->get('/profile')->assertRedirect(route('password.force'));
        $this->actingAs($user)->get(route('password.force'))->assertOk()->assertSee('Choose your own password');
    }

    public function test_user_can_set_a_new_password_and_continue(): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $this->actingAs($user)->put(route('password.force.update'), [
            'current_password' => UserFactory::PASSWORD,
            'password' => 'MyOwnPass2026',
            'password_confirmation' => 'MyOwnPass2026',
        ])->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('MyOwnPass2026', $user->password));
        $this->assertNotNull($user->password_changed_at);
        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    /** @dataProvider weakPasswords */
    public function test_password_policy_is_enforced(string $weak): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $this->actingAs($user)->put(route('password.force.update'), [
            'current_password' => UserFactory::PASSWORD,
            'password' => $weak,
            'password_confirmation' => $weak,
        ])->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public static function weakPasswords(): array
    {
        return [
            'too short' => ['Ab1defg'],
            'no upper case' => ['abcdefg12'],
            'no lower case' => ['ABCDEFG12'],
            'no number' => ['Abcdefghij'],
        ];
    }

    public function test_new_password_must_differ_from_the_temporary_one(): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $this->actingAs($user)->put(route('password.force.update'), [
            'current_password' => UserFactory::PASSWORD,
            'password' => UserFactory::PASSWORD,
            'password_confirmation' => UserFactory::PASSWORD,
        ])->assertSessionHasErrors('password');
    }

    public function test_user_can_still_sign_out_before_changing(): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
