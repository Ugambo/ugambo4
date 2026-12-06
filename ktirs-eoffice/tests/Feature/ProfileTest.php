<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->staff_id);
    }

    public function test_user_can_update_phone_and_email_preference_only(): void
    {
        $user = User::factory()->create(['email_notifications' => true]);
        $originalEmail = $user->email;

        $this->actingAs($user)->patch('/profile', [
            'phone' => '08031234567',
            'email_notifications' => '0',
            'email' => 'hijack@example.com',
            'name' => 'Someone Else',
            'rank' => 'ec',
        ])->assertSessionHasNoErrors()->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('08031234567', $user->phone);
        $this->assertFalse($user->email_notifications);
        $this->assertSame($originalEmail, $user->email);
        $this->assertNotSame('Someone Else', $user->name);
        $this->assertSame('staff', $user->rank->value);
    }

    public function test_users_cannot_delete_their_own_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->delete('/profile')->assertStatus(405);
        $this->assertNotNull($user->fresh());
    }
}
