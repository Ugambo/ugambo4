<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DelegationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_delegation_and_the_delegate_can_act_for_the_principal(): void
    {
        $admin = $this->admin();
        $ec = $this->userOfRank(Rank::ExecutiveChairman);
        $pa = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.delegations.store'), [
            'principal_id' => $ec->id, 'delegate_id' => $pa->id, 'starts_on' => now()->toDateString(), 'reason' => 'PA to the EC',
        ])->assertRedirect(route('admin.delegations.index'));

        $this->assertTrue($pa->canActFor($ec));
        $this->assertTrue($pa->currentPrincipals()->contains($ec));
        $this->assertFalse($ec->canActFor($pa));
        $this->actingAs($pa)->get('/dashboard')->assertSee('act on behalf of');
    }

    public function test_delegation_only_applies_between_its_dates(): void
    {
        $principal = $this->userOfRank(Rank::Director);
        $delegate = User::factory()->create();
        Delegation::create([
            'principal_id' => $principal->id, 'delegate_id' => $delegate->id,
            'starts_on' => now()->addDays(2)->toDateString(), 'ends_on' => now()->addDays(5)->toDateString(), 'is_active' => true,
        ]);

        $this->assertFalse($delegate->canActFor($principal));
        $this->travel(3)->days();
        $this->assertTrue($delegate->canActFor($principal));
        $this->travel(3)->days();
        $this->assertFalse($delegate->canActFor($principal));
    }

    public function test_revoked_delegation_stops_immediately(): void
    {
        $admin = $this->admin();
        $principal = $this->userOfRank(Rank::Director);
        $delegate = User::factory()->create();
        $delegation = Delegation::create([
            'principal_id' => $principal->id, 'delegate_id' => $delegate->id, 'starts_on' => now()->toDateString(), 'is_active' => true,
        ]);

        $this->actingAs($admin)->patch(route('admin.delegations.revoke', $delegation))->assertRedirect();

        $this->assertFalse($delegate->canActFor($principal));
        $this->assertSame('Revoked', $delegation->fresh()->statusLabel());
    }

    public function test_cannot_delegate_to_yourself_or_end_before_start(): void
    {
        $admin = $this->admin();
        $principal = $this->userOfRank(Rank::Director);

        $this->actingAs($admin)->post(route('admin.delegations.store'), [
            'principal_id' => $principal->id, 'delegate_id' => $principal->id,
            'starts_on' => '2027-01-10', 'ends_on' => '2027-01-01', 'reason' => 'x',
        ])->assertSessionHasErrors(['delegate_id', 'ends_on']);
    }
}
