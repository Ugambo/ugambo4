<?php

namespace Tests\Feature\Ict;

use App\Enums\AssetStatus;
use App\Enums\Rank;
use App\Enums\TicketStatus;
use App\Models\IctAsset;
use App\Models\IctLicence;
use App\Models\IctTicket;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate B stands in for ICT: its Director is the ICT manager and Staff B an ICT officer.
 * Staff A (in Director A's department, on HOD A's unit) raises requests; Staff A2 is a colleague
 * who must not see them; Director A and HOD A see their department's and unit's.
 */
class IctTest extends DocumentTestCase
{
    private User $tech;

    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.ict_department' => 'DIRB']);
        $this->tech = $this->staffB->assignRole(Roles::ICT_OFFICER);
        $this->auditor = $this->userOfRank(Rank::Staff, ['name' => 'Auditor'])->assignRole(Roles::AUDITOR);
    }

    private function asset(array $overrides = []): IctAsset
    {
        $this->actingAs($this->tech)->post(route('ict.assets.store'), array_merge([
            'category' => 'laptop', 'make' => 'SampleBook', 'model' => 'Pro', 'serial_number' => 'SN-1', 'acquired_on' => '2025-01-10', 'cost' => '900000',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return IctAsset::latest('id')->first();
    }

    public function test_equipment_is_registered_issued_repaired_and_disposed_with_its_history(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->get(route('ict.assets.create'))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('ict.assets.index'))->assertForbidden();

        $laptop = $this->asset(['assigned_to' => $this->staffA->id]);
        $this->assertStringStartsWith('KTIRS/DIRB/AST/2026/', $laptop->tag);
        $this->assertSame(AssetStatus::Assigned, $laptop->status);
        $this->assertSame($this->a->id, $laptop->directorate_id);
        $this->assertSame($this->deptA->id, $laptop->department_id);
        $this->assertSame(['registered', 'assigned'], $laptop->movements()->pluck('action')->all());
        Notification::assertSentTo($this->staffA, OfficeNotice::class);

        // The same serial number from the same maker is refused; a tag already carried is kept
        $this->actingAs($this->tech)->post(route('ict.assets.store'), ['category' => 'laptop', 'make' => 'SampleBook', 'serial_number' => 'SN-1'])->assertSessionHasErrors('serial_number');
        $printer = $this->asset(['category' => 'printer', 'make' => 'Sampleprint', 'serial_number' => 'P-1', 'tag' => 'old-tag-17', 'directorate_id' => $this->a->id, 'location' => 'General office']);
        $this->assertSame('OLD-TAG-17', $printer->tag);
        $this->assertSame(AssetStatus::Assigned, $printer->status);
        $this->assertNull($printer->assigned_to);

        // Staff see their own equipment; their Director and unit head see the department's; colleagues do not
        $this->actingAs($this->staffA)->get(route('ict.assets.mine'))->assertOk()->assertSee($laptop->tag)->assertDontSee('Sampleprint');
        $this->actingAs($this->staffA)->get(route('ict.assets.show', $laptop))->assertOk()->assertDontSee('Dispose of');
        $this->actingAs($this->staffA2)->get(route('ict.assets.show', $laptop))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('ict.assets.index'))->assertOk()->assertSee($laptop->tag)->assertSee('OLD-TAG-17');
        $this->actingAs($this->hodA)->get(route('ict.assets.index'))->assertOk()->assertSee($laptop->tag)->assertDontSee('Sampleprint');
        $this->actingAs($this->auditor)->get(route('ict.assets.index'))->assertOk()->assertSee('OLD-TAG-17');
        $this->actingAs($this->staffA)->get(route('ict.assets.handover', $laptop))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Repair, back, faulty; the manager disposes only once it is back in the store
        $this->actingAs($this->tech)->post(route('ict.assets.action', $laptop), ['action' => 'repair'])->assertSessionHasErrors('note');
        $this->actingAs($this->tech)->post(route('ict.assets.action', $laptop), ['action' => 'repair', 'note' => 'Screen cracked'])->assertSessionHasNoErrors();
        $this->actingAs($this->tech)->post(route('ict.assets.action', $laptop), ['action' => 'repaired', 'note' => 'Screen replaced'])->assertSessionHasNoErrors();
        $this->assertSame(AssetStatus::Assigned, $laptop->fresh()->status);
        $this->assertSame($this->staffA->id, $laptop->fresh()->assigned_to);
        $this->actingAs($this->tech)->post(route('ict.assets.dispose', $laptop), ['method' => 'scrapped', 'disposed_on' => '2026-12-07', 'disposal_note' => 'x'])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('ict.assets.dispose', $laptop), ['method' => 'scrapped', 'disposed_on' => '2026-12-07', 'disposal_note' => 'Board approval'])
            ->assertSessionHasErrors('method');
        $this->actingAs($this->tech)->post(route('ict.assets.action', $laptop), ['action' => 'return'])->assertSessionHasNoErrors();
        $this->assertNull($laptop->fresh()->assigned_to);
        $this->assertSame(AssetStatus::InStore, $laptop->fresh()->status);
        // The Director of ICT proposes; the EC approves (by default) before it is carried out
        $this->actingAs($this->dirB)->post(route('ict.assets.dispose', $laptop), ['method' => 'auction', 'disposed_on' => '2026-12-07', 'disposal_note' => 'Sold for ₦50,000'])
            ->assertSessionHasErrors('method');
        $this->actingAs($this->tech)->post(route('ict.assets.disposal.propose', $laptop), ['proposed_method' => 'auction', 'reason' => 'Old'])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('ict.assets.disposal.propose', $laptop), ['proposed_method' => 'auction', 'reason' => 'Beyond economic repair.'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($laptop->fresh()->awaitsDisposalApproval());
        Notification::assertSentTo($this->ec, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Disposal to approve: '.$laptop->tag));
        $this->actingAs($this->dirB)->post(route('ict.assets.disposal.decide', $laptop), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->ec)->get(route('ict.assets.show', $laptop))->assertOk()->assertSee('Approve the disposal');
        $this->actingAs($this->ec)->post(route('ict.assets.disposal.decide', $laptop), ['decision' => 'refuse'])->assertSessionHasErrors('note');
        $this->actingAs($this->ec)->post(route('ict.assets.disposal.decide', $laptop), ['decision' => 'refuse', 'note' => 'Give it to the training room.'])->assertSessionHasNoErrors();
        $this->assertNull($laptop->fresh()->disposal_requested_at);
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Disposal not approved'));
        $this->actingAs($this->dirB)->post(route('ict.assets.disposal.propose', $laptop), ['proposed_method' => 'auction', 'reason' => 'The training room does not want it.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->ec)->post(route('ict.assets.disposal.decide', $laptop), ['decision' => 'approve', 'note' => 'Auction with the others.'])->assertSessionHasNoErrors();
        $this->assertTrue($laptop->fresh()->disposalApproved());
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Disposal approved'));
        $this->actingAs($this->dirB)->get(route('ict.assets.show', $laptop))->assertOk()->assertSee('Record the disposal');
        $this->actingAs($this->dirB)->post(route('ict.assets.dispose', $laptop), ['method' => 'auction', 'disposed_on' => '2026-12-07', 'disposal_note' => 'Sold for ₦50,000'])
            ->assertSessionHasNoErrors();
        $this->assertSame(AssetStatus::Disposed, $laptop->fresh()->status);
        $this->assertSame(['registered', 'assigned', 'repair', 'repaired', 'returned', 'disposal_proposed', 'disposal_refused', 'disposal_proposed', 'disposal_approved', 'disposed'],
            $laptop->movements()->pluck('action')->all());

        // Set to the ED over ICT: the ED approves; a proposal by the approver is approved at once
        Setting::put('ict_disposal_approver', 'ed');
        $old = $this->asset(['serial_number' => 'SN-OLD']);
        $this->actingAs($this->dirB)->post(route('ict.assets.disposal.propose', $old), ['proposed_method' => 'scrapped', 'reason' => 'Dead.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->ed, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Disposal to approve: '.$old->tag));
        $this->actingAs($this->ec)->post(route('ict.assets.disposal.decide', $old), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->ed)->post(route('ict.assets.disposal.decide', $old), ['decision' => 'approve'])->assertSessionHasNoErrors();
        Setting::put('ict_disposal_approver', 'director');
        $spare = $this->asset(['serial_number' => 'SN-SPARE']);
        $this->actingAs($this->dirB)->post(route('ict.assets.disposal.propose', $spare), ['proposed_method' => 'donated', 'reason' => 'Surplus.'])->assertSessionHasNoErrors();
        $this->assertTrue($spare->fresh()->disposalApproved());
        $this->actingAs($this->staffA)->get(route('ict.assets.mine'))->assertSee('No equipment is recorded as issued to you.');
    }

    public function test_a_request_is_raised_assigned_resolved_rated_and_reopened(): void
    {
        Notification::fake();
        $laptop = $this->asset(['assigned_to' => $this->staffA->id]);
        $other = $this->asset(['serial_number' => 'SN-2', 'assigned_to' => $this->staffA2->id]);

        $this->actingAs($this->staffA)->post(route('ict.tickets.store'), [
            'category' => 'hardware', 'priority' => 'high', 'subject' => 'Laptop will not start', 'details' => 'Black screen.', 'ict_asset_id' => $other->id,
        ])->assertSessionHasErrors('ict_asset_id');
        $this->actingAs($this->staffA)->post(route('ict.tickets.store'), [
            'category' => 'hardware', 'priority' => 'high', 'subject' => 'Laptop will not start', 'details' => 'Black screen.', 'ict_asset_id' => $laptop->id,
        ])->assertRedirect();
        $ticket = IctTicket::sole();
        $this->assertStringStartsWith('KTIRS/DIRB/TKT/2026/', $ticket->number);
        $this->assertSame('2026-12-08', $ticket->due_on->toDateString()); // high: one working day
        $this->assertSame($this->a->id, $ticket->directorate_id);
        Notification::assertSentTo([$this->tech, $this->dirB], OfficeNotice::class);

        // Who sees it
        $this->actingAs($this->staffA2)->get(route('ict.tickets.show', $ticket))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('ict.tickets.show', $ticket))->assertOk();
        $this->actingAs($this->hodA)->get(route('ict.tickets.index', ['status' => 'all']))->assertOk()->assertSee('Laptop will not start');
        $this->actingAs($this->staffA2)->get(route('ict.tickets.index', ['status' => 'all']))->assertOk()->assertDontSee('Laptop will not start');

        // The requester cannot work it; an officer takes it; only a manager reassigns
        $this->actingAs($this->staffA)->post(route('ict.tickets.resolve', $ticket), ['resolution' => 'x'])->assertForbidden();
        $this->actingAs($this->tech)->post(route('ict.tickets.assign', $ticket), ['assigned_to' => $this->tech->id])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
        $this->actingAs($this->tech)->post(route('ict.tickets.assign', $ticket), ['assigned_to' => $this->dirB->id])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('ict.tickets.assign', $ticket), ['assigned_to' => $this->staffA2->id])->assertSessionHasErrors('assigned_to');

        // An internal note is not shown to the requester; a reply is
        $this->actingAs($this->tech)->post(route('ict.tickets.comment', $ticket), ['body' => 'Likely the motherboard', 'internal' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->tech)->post(route('ict.tickets.comment', $ticket), ['body' => 'Bring it to ICT please'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->get(route('ict.tickets.show', $ticket))->assertOk()->assertSee('Bring it to ICT please')->assertDontSee('Likely the motherboard');
        $this->actingAs($this->tech)->get(route('ict.tickets.show', $ticket))->assertSee('Likely the motherboard');

        // Priority change moves the deadline; on hold; resolve; the requester confirms and rates
        $this->actingAs($this->tech)->post(route('ict.tickets.priority', $ticket), ['priority' => 'low', 'reason' => 'A spare laptop was given'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14', $ticket->fresh()->due_on->toDateString());
        $this->actingAs($this->tech)->post(route('ict.tickets.comment', $ticket), ['body' => 'Waiting for a part', 'hold' => 1])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::OnHold, $ticket->fresh()->status);
        $this->actingAs($this->tech)->post(route('ict.tickets.resolve', $ticket), ['resolution' => 'Motherboard replaced'])->assertSessionHasNoErrors();
        $this->actingAs($this->tech)->post(route('ict.tickets.close', $ticket), ['rating' => 5])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('ict.tickets.reopen', $ticket), ['reason' => 'Still beeps'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->resolved_at);
        $this->actingAs($this->tech)->post(route('ict.tickets.resolve', $ticket), ['resolution' => 'Memory reseated'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->post(route('ict.tickets.close', $ticket), ['rating' => 4, 'feedback' => 'Good'])->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(TicketStatus::Closed, $ticket->status);
        $this->assertSame(4, $ticket->rating);
        $this->assertTrue($ticket->resolvedOnTime());
        $this->actingAs($this->staffA)->post(route('ict.tickets.comment', $ticket), ['body' => 'More'])->assertSessionHasErrors('body');
    }

    public function test_critical_requests_are_due_the_same_day_and_unconfirmed_fixes_close_themselves(): void
    {
        $this->actingAs($this->staffA)->post(route('ict.tickets.store'), ['category' => 'network', 'priority' => 'critical', 'subject' => 'No network', 'details' => 'Whole floor'])->assertRedirect();
        $this->assertSame('2026-12-07', IctTicket::sole()->due_on->toDateString());

        $this->travelTo('2026-12-12 10:00'); // a Saturday: due the next working day
        $this->actingAs($this->staffA2)->post(route('ict.tickets.store'), ['category' => 'network', 'priority' => 'critical', 'subject' => 'Still none', 'details' => 'x'])->assertRedirect();
        $this->assertSame('2026-12-14', IctTicket::latest('id')->first()->due_on->toDateString());

        // A staff member cannot raise a request for someone else; an officer can
        $this->actingAs($this->staffA)->post(route('ict.tickets.store'), ['requester_id' => $this->staffA2->id, 'category' => 'other', 'priority' => 'low', 'subject' => 'x', 'details' => 'x'])->assertForbidden();
        $this->travelTo('2026-12-14 09:00');
        $this->actingAs($this->tech)->post(route('ict.tickets.store'), ['requester_id' => $this->staffA2->id, 'category' => 'email', 'priority' => 'normal', 'subject' => 'Phoned in', 'details' => 'x', 'take' => 1])->assertRedirect();
        $phoned = IctTicket::latest('id')->first();
        $this->assertSame($this->staffA2->id, $phoned->requester_id);
        $this->assertSame($this->tech->id, $phoned->assigned_to);
        $this->actingAs($this->tech)->post(route('ict.tickets.resolve', $phoned), ['resolution' => 'Done'])->assertSessionHasNoErrors();

        $this->travelTo('2026-12-18 09:00');
        $this->artisan('ict:reminders')->assertSuccessful();
        $this->assertSame(TicketStatus::Resolved, $phoned->fresh()->status);
        $this->travelTo('2026-12-21 09:00'); // five working days after the fix
        $this->artisan('ict:reminders')->assertSuccessful();
        $this->assertSame(TicketStatus::Closed, $phoned->fresh()->status);
        $this->assertTrue($phoned->fresh()->auto_closed);
    }

    public function test_licences_are_renewed_and_reminded_and_reports_respect_access(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->get(route('ict.licences.index'))->assertForbidden();
        $this->actingAs($this->tech)->post(route('ict.licences.store'), ['name' => 'Antivirus', 'kind' => 'antivirus', 'starts_on' => '2026-01-06', 'expires_on' => '2026-01-05'])
            ->assertSessionHasErrors('expires_on');
        $this->actingAs($this->tech)->post(route('ict.licences.store'), [
            'name' => 'Antivirus', 'kind' => 'antivirus', 'starts_on' => '2026-01-06', 'expires_on' => '2027-01-05', 'cost' => '2400000', 'responsible_id' => $this->tech->id,
        ])->assertRedirect();
        $licence = IctLicence::sole();
        $this->assertSame('expiring', $licence->state()); // 29 days left, within the 30-day notice

        $this->travelTo('2026-12-22 08:00'); // 14 days before
        $this->artisan('ict:reminders')->assertSuccessful();
        Notification::assertSentTo([$this->tech, $this->dirB], OfficeNotice::class, fn (OfficeNotice $n) => str_contains($n->detail, 'Antivirus'));

        $this->actingAs($this->tech)->post(route('ict.licences.renew', $licence), ['starts_on' => '2027-01-06', 'expires_on' => '2027-01-01'])->assertSessionHasErrors('expires_on');
        $this->actingAs($this->tech)->post(route('ict.licences.renew', $licence), ['starts_on' => '2027-01-06', 'expires_on' => '2028-01-05', 'cost' => '2600000', 'reference' => 'PV 42'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2028-01-05', $licence->fresh()->expires_on->toDateString());
        $this->assertSame(1, $licence->renewals()->count());
        $this->actingAs($this->tech)->delete(route('ict.licences.destroy', $licence))->assertForbidden();

        // Reports: ICT and auditors see all; a Director sees their department's help desk and assets, not licences
        $this->actingAs($this->auditor)->get(route('ict.reports', ['report' => 'licences']))->assertOk()->assertSee('Antivirus')->assertSee('PV 42');
        $this->actingAs($this->dirA)->get(route('ict.reports', ['report' => 'licences']))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('ict.reports', ['report' => 'helpdesk']))->assertOk();
        $this->actingAs($this->staffA)->get(route('ict.reports'))->assertForbidden();
        foreach (['helpdesk', 'technicians', 'assets', 'licences'] as $r) {
            $this->actingAs($this->dirB)->get(route('ict.reports', ['report' => $r]))->assertOk();
            $this->actingAs($this->dirB)->get(route('ict.reports', ['report' => $r, 'export' => 'csv']))->assertOk();
        }
        $this->actingAs($this->dirB)->get(route('ict.reports', ['report' => 'assets', 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Everyone sees the ICT section and their own requests
        $this->actingAs($this->staffA2)->get(route('dashboard'))->assertOk()->assertSee('My ICT requests')->assertSee('My equipment')->assertDontSee('Asset register');
        $this->actingAs($this->dirB)->get(route('dashboard'))->assertOk()->assertSee('Licences to renew');
    }
}
