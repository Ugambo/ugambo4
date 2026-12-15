<?php

namespace Tests\Feature\Security;

use App\Enums\GatePassStatus;
use App\Enums\IncidentStatus;
use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\GateEntry;
use App\Models\GatePass;
use App\Models\KeyIssue;
use App\Models\SecurityIncident;
use App\Models\SecurityKey;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/** A unit SEU stands in for Security: its head and a security officer. Directorate A's staff ask for gate passes. */
class SecurityTest extends DocumentTestCase
{
    private User $head;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.security_department' => 'SEU']);
        $seu = Directorate::factory()->create(['name' => 'Security', 'abbreviation' => 'SEU']);
        $this->head = $this->userOfRank(Rank::Director, ['name' => 'Head of Security', 'directorate_id' => $seu->id]);
        $seu->update(['head_user_id' => $this->head->id]);
        $this->officer = $this->userOfRank(Rank::Staff, ['name' => 'Guard One', 'directorate_id' => $seu->id])->assignRole(Roles::SECURITY_OFFICER);
    }

    public function test_a_gate_pass_is_approved_by_the_head_of_department_and_checked_out_and_back(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->post(route('security.passes.store'), ['items' => 'Laptop, tag 0231', 'reason' => 'repair', 'returnable' => '1'])
            ->assertSessionHasErrors('expected_return_on');
        $this->actingAs($this->staffA)->post(route('security.passes.store'), ['items' => 'Laptop, tag 0231', 'reason' => 'repair', 'returnable' => '1', 'expected_return_on' => '2026-12-09'])
            ->assertSessionHasNoErrors();
        $pass = GatePass::sole();
        $this->assertSame($this->dirA->id, $pass->approver_id);
        Notification::assertSentTo($this->dirA, OfficeNotice::class);

        // The officer cannot let it out before approval; another director cannot approve
        $this->actingAs($this->officer)->post(route('security.passes.out', $pass))->assertSessionHasErrors('pass');
        $this->actingAs($this->dirB)->post(route('security.passes.decide', $pass), ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($this->dirA)->post(route('security.passes.decide', $pass), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->post(route('security.passes.out', $pass))->assertForbidden();
        $this->actingAs($this->officer)->post(route('security.passes.out', $pass))->assertSessionHasNoErrors();
        $this->assertSame(GatePassStatus::Out, $pass->fresh()->status);

        // Overdue: the morning reminder tells the requester
        $this->travelTo('2026-12-11 08:00');
        $this->assertTrue($pass->fresh()->isOverdue());
        $this->artisan('security:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->headline === 'Property not back on time');

        $this->actingAs($this->officer)->post(route('security.passes.returned', $pass), ['return_note' => 'All back'])->assertSessionHasNoErrors();
        $this->assertSame(GatePassStatus::Returned, $pass->fresh()->status);
        $this->actingAs($this->staffB)->get(route('security.passes.show', $pass))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('security.passes.pdf', $pass))->assertOk()->assertHeader('content-type', 'application/pdf');

        // A pass that is not to come back is closed once out; a head's own pass goes to their ED
        $this->actingAs($this->dirA)->post(route('security.passes.store'), ['items' => 'Old chairs', 'reason' => 'disposal', 'returnable' => '0'])->assertSessionHasNoErrors();
        $this->assertSame($this->ed->id, GatePass::latest('id')->first()->approver_id);
    }

    public function test_the_gate_log_signs_people_in_and_out_and_only_security_sees_it(): void
    {
        Setting::put('gate_names', 'Main gate, Back gate');
        $this->actingAs($this->officer)->post(route('security.gate.store'), ['kind' => 'vehicle', 'gate' => 'Main gate', 'name' => 'Driver', 'purpose' => 'Delivery'])
            ->assertSessionHasErrors('plate_number');
        $this->actingAs($this->officer)->post(route('security.gate.store'), ['kind' => 'visitor', 'gate' => 'Side gate', 'name' => 'Visitor', 'purpose' => 'Meeting'])
            ->assertSessionHasErrors('gate');
        $this->actingAs($this->officer)->post(route('security.gate.store'), ['kind' => 'vehicle', 'gate' => 'Back gate', 'name' => 'Bala', 'plate_number' => 'ktn  123 ab',
            'purpose' => 'Delivery', 'host_id' => $this->staffA->id])->assertSessionHasNoErrors();
        $entry = GateEntry::sole();
        $this->assertSame('KTN 123 AB', $entry->plate_number);

        $this->actingAs($this->officer)->get(route('security.gate.index'))->assertOk()->assertSee('KTN 123 AB');
        $this->actingAs($this->staffA)->get(route('security.gate.index'))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('security.gate.store'), [])->assertForbidden();

        $this->actingAs($this->officer)->post(route('security.gate.out', $entry))->assertSessionHasNoErrors();
        $this->assertNotNull($entry->fresh()->out_at);
        $this->assertSame(0, GateEntry::onPremises()->count());
        $this->actingAs($this->officer)->post(route('security.gate.out', $entry))->assertSessionHasErrors('note');
    }

    public function test_anyone_reports_an_incident_a_serious_one_tells_the_ec_and_the_head_closes_it(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->post(route('security.incidents.store'), ['kind' => 'trespass', 'severity' => 'high', 'occurred_at' => '2026-12-07 02:00',
            'location' => 'Back fence', 'description' => 'Two men climbed the fence.'])->assertSessionHasNoErrors();
        $incident = SecurityIncident::sole();
        $this->assertStringContainsString('/SEU/INC/2026/0001', $incident->number);
        Notification::assertSentTo([$this->officer, $this->head, $this->ec], OfficeNotice::class);

        $this->actingAs($this->staffB)->get(route('security.incidents.show', $incident))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('security.incidents.show', $incident))->assertOk();

        $this->actingAs($this->officer)->post(route('security.incidents.assign', $incident), ['assigned_to' => $this->staffA->id])->assertSessionHasErrors('assigned_to');
        $this->actingAs($this->officer)->post(route('security.incidents.assign', $incident), ['assigned_to' => $this->officer->id])->assertSessionHasNoErrors();
        $this->assertSame(IncidentStatus::Investigating, $incident->fresh()->status);
        $this->actingAs($this->officer)->post(route('security.incidents.police', $incident), ['police_informed' => '1', 'police_station' => 'Central'])->assertSessionHasNoErrors();
        $this->assertTrue($incident->fresh()->police_informed);

        // Only the head (or the EC) closes it; the reporter is told
        $this->actingAs($this->officer)->post(route('security.incidents.close', $incident), ['findings' => 'x', 'action_taken' => 'y'])->assertForbidden();
        $this->actingAs($this->head)->post(route('security.incidents.close', $incident), ['findings' => 'Fence cut.', 'action_taken' => 'Fence repaired.'])->assertSessionHasNoErrors();
        $this->assertSame(IncidentStatus::Closed, $incident->fresh()->status);
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->detail === 'Fence repaired.');
        $this->actingAs($this->staffA)->get(route('security.incidents.pdf', $incident))->assertOk();
    }

    public function test_keys_are_signed_out_due_back_at_the_set_time_and_chased_when_late(): void
    {
        Notification::fake();
        Setting::put('key_return_time', '17:30');
        $this->actingAs($this->officer)->post(route('security.keys.store'), ['tag' => 'k-001', 'label' => 'Stores', 'copies' => 1])->assertForbidden();
        $this->actingAs($this->head)->post(route('security.keys.store'), ['tag' => 'k-001', 'label' => 'Stores', 'copies' => 1])->assertSessionHasNoErrors();
        $key = SecurityKey::sole();
        $this->assertSame('K-001', $key->tag);

        $this->actingAs($this->officer)->post(route('security.keys.issue', $key), ['issued_to' => $this->staffA->id])->assertSessionHasNoErrors();
        $issue = KeyIssue::sole();
        $this->assertSame('2026-12-07 17:30', $issue->due_back_at->format('Y-m-d H:i'));
        $this->actingAs($this->officer)->post(route('security.keys.issue', $key), ['issued_to' => $this->staffB->id])->assertSessionHasErrors('issued_to');

        $this->travelTo('2026-12-07 18:40');
        $this->artisan('security:reminders --keys')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->headline === 'Return the key');
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'Keys not returned');

        // Signed out after the time: due back tomorrow
        $this->actingAs($this->officer)->post(route('security.keys.returned', $issue))->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('security.keys.issue', $key), ['issued_to' => $this->staffB->id])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-08 17:30', KeyIssue::latest('id')->first()->due_back_at->format('Y-m-d H:i'));

        // Lost: the key cannot be signed out until it is found
        $this->actingAs($this->officer)->post(route('security.keys.lost', KeyIssue::latest('id')->first()), ['note' => 'Dropped on the way home'])->assertSessionHasNoErrors();
        $this->assertNotNull($key->fresh()->lost_at);
        $this->actingAs($this->officer)->post(route('security.keys.issue', $key), ['issued_to' => $this->staffA->id])->assertSessionHasErrors('issued_to');
        $this->actingAs($this->staffA)->get(route('security.keys.index'))->assertForbidden();

        foreach (['gate', 'passes', 'incidents', 'keys'] as $report) {
            $this->actingAs($this->head)->get(route('security.reports', ['report' => $report]))->assertOk();
        }
    }
}
