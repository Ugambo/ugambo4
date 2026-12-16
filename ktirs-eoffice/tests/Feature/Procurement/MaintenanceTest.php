<?php

namespace Tests\Feature\Procurement;

use App\Enums\Rank;
use App\Models\FixedAsset;
use App\Models\IctAsset;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentTestCase;

class MaintenanceTest extends DocumentTestCase
{
    private function officer(string $permission): User
    {
        $u = $this->userOfRank(Rank::Staff, ['directorate_id' => $this->a->id]);
        $u->givePermissionTo($permission);

        return $u;
    }

    private function fixedAsset(array $extra = []): FixedAsset
    {
        return FixedAsset::create(array_merge([
            'tag' => 'KTIRS/FA/GEN/'.Str::random(4), 'name' => '100 kVA generator', 'category' => 'generator', 'condition' => 'good',
            'status' => 'in_use', 'location' => 'Generator house', 'directorate_id' => $this->a->id, 'acquired_on' => '2024-01-10', 'cost' => 9500000, 'created_by' => $this->dirA->id,
        ], $extra));
    }

    public function test_officers_record_maintenance_and_the_schedule_moves_on(): void
    {
        $officer = $this->officer(Roles::DO_PROCUREMENT);
        $asset = $this->fixedAsset();

        $this->actingAs($this->staffA)->post(route('procurement.assets.maintenance', $asset), ['kind' => 'service', 'done_on' => today()->toDateString(), 'description' => 'Oil change'])->assertForbidden();

        $this->actingAs($officer)->post(route('procurement.assets.schedule', $asset), ['service_interval_months' => 3])->assertSessionHasNoErrors();
        $this->assertSame(today()->addMonthsNoOverflow(3)->toDateString(), $asset->fresh()->next_service_on->toDateString());

        $done = today()->subDays(2);
        $this->actingAs($officer)->post(route('procurement.assets.maintenance', $asset), [
            'kind' => 'service', 'done_on' => $done->toDateString(), 'description' => 'Oil and filters changed; 1,240 hours.', 'cost' => '185000', 'done_by' => 'Generator Works Ltd',
        ])->assertSessionHasNoErrors();
        $asset->refresh();
        $this->assertSame($done->copy()->addMonthsNoOverflow(3)->toDateString(), $asset->next_service_on->toDateString(), 'A routine service sets the next one by the interval');
        $this->assertSame(1, $asset->maintenance()->count());

        // A repair does not move the service on; a date in the future is refused
        $this->actingAs($officer)->post(route('procurement.assets.maintenance', $asset), ['kind' => 'repair', 'done_on' => today()->toDateString(), 'description' => 'Starter motor replaced'])->assertSessionHasNoErrors();
        $this->assertSame($done->copy()->addMonthsNoOverflow(3)->toDateString(), $asset->fresh()->next_service_on->toDateString());
        $this->actingAs($officer)->post(route('procurement.assets.maintenance', $asset), ['kind' => 'repair', 'done_on' => today()->addDay()->toDateString(), 'description' => 'x'])->assertSessionHasErrors('done_on');

        $this->actingAs($officer)->get(route('procurement.assets.show', $asset))->assertOk()->assertSee('Starter motor replaced')->assertSee('Generator Works Ltd')->assertSee('Record maintenance');
        $this->actingAs($officer)->get(route('procurement.maintenance'))->assertOk()->assertSee('₦185,000.00');
        $this->actingAs($this->staffA)->get(route('procurement.maintenance'))->assertForbidden();
    }

    public function test_due_assets_are_listed_and_officers_reminded_on_mondays(): void
    {
        Notification::fake();
        $officer = $this->officer(Roles::DO_PROCUREMENT);
        $late = $this->fixedAsset(['next_service_on' => today()->subDays(3)->toDateString(), 'service_interval_months' => 6]);
        $later = $this->fixedAsset(['next_service_on' => today()->addMonths(2)->toDateString()]);

        $this->actingAs($officer)->get(route('procurement.maintenance'))->assertOk()->assertSee($late->tag)->assertDontSee($later->tag);

        $this->travelTo(now()->next('Monday')->setTime(8, 0));
        $this->artisan('procurement:reminders')->assertSuccessful();
        Notification::assertSentTo($officer, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'due for service'));
    }

    public function test_ict_equipment_has_a_log_kept_by_ict(): void
    {
        $ict = $this->officer(Roles::DO_ICT);
        $asset = IctAsset::create(['tag' => 'KTIRS/ICT/SRV/0001', 'category' => 'ups', 'make' => 'APC', 'model' => 'Smart-UPS 3000', 'status' => 'in_store', 'created_by' => $ict->id]);
        $this->actingAs($ict)->post(route('ict.assets.maintenance', $asset), ['kind' => 'inspection', 'done_on' => today()->toDateString(), 'description' => 'Fans and disks checked', 'next_due_on' => today()->addMonths(6)->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame(today()->addMonths(6)->toDateString(), $asset->fresh()->next_service_on->toDateString());
        $this->actingAs($ict)->get(route('ict.assets.show', $asset))->assertOk()->assertSee('Fans and disks checked');
        $this->actingAs($this->officer(Roles::DO_PROCUREMENT))->post(route('ict.assets.maintenance', $asset), ['kind' => 'repair', 'done_on' => today()->toDateString(), 'description' => 'x'])->assertForbidden();
    }
}
