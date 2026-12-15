<?php

namespace Tests\Feature\NonTaxRevenue;

use App\Enums\NtrReturnStatus;
use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\NtrFollowUp;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/** A unit NTRD stands in for Non-Tax Revenue: its Director and two officers. */
class NtrTest extends DocumentTestCase
{
    private Directorate $ntrd;

    private User $head;

    private User $officer;

    private User $officer2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.ntr_department' => 'NTRD']);
        $this->ntrd = Directorate::factory()->create(['name' => 'Non-Tax Revenue', 'abbreviation' => 'NTRD', 'supervising_ed_id' => $this->ed->id]);
        $this->head = $this->userOfRank(Rank::Director, ['name' => 'Director NTR', 'directorate_id' => $this->ntrd->id]);
        $this->ntrd->update(['head_user_id' => $this->head->id]);
        $this->officer = $this->userOfRank(Rank::Staff, ['name' => 'NTR Officer', 'directorate_id' => $this->ntrd->id])->assignRole(Roles::NTR_OFFICER);
        $this->officer2 = $this->userOfRank(Rank::Staff, ['name' => 'NTR Officer Two', 'directorate_id' => $this->ntrd->id])->assignRole(Roles::NTR_OFFICER);
    }

    private function mda(array $overrides = []): NtrMda
    {
        $this->actingAs($this->officer)->post(route('ntr.mdas.store'), array_merge([
            'name' => 'Ministry of Lands', 'abbreviation' => 'MOL', 'kind' => 'ministry', 'revenue_items' => 'Land fees',
            'frequency' => 'monthly', 'returns_from' => '2026-08', 'desk_officer_id' => $this->officer->id,
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return NtrMda::latest('id')->first();
    }

    private function recordReturn(NtrMda $mda, int $month, array $overrides = [], ?User $by = null): NtrReturn
    {
        $this->actingAs($by ?? $this->officer)->post(route('ntr.returns.store', $mda), array_merge([
            'year' => 2026, 'month' => $month, 'received_on' => '2026-12-01', 'collected' => 1_000_000, 'remitted' => 1_000_000,
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return NtrReturn::latest('id')->first();
    }

    public function test_only_ntr_officers_and_those_above_them_see_the_register(): void
    {
        $mda = $this->mda();
        foreach ([$this->officer, $this->head, $this->ec, $this->ed] as $user) {
            $this->actingAs($user)->get(route('ntr.mdas.index'))->assertOk()->assertSee('Ministry of Lands');
            $this->actingAs($user)->get(route('ntr.mdas.show', $mda))->assertOk();
        }
        foreach ([$this->staffA, $this->dirA, $this->hr] as $user) {
            $this->actingAs($user)->get(route('ntr.mdas.index'))->assertForbidden();
            $this->actingAs($user)->get(route('ntr.mdas.show', $mda))->assertForbidden();
            $this->actingAs($user)->get(route('ntr.returns.index'))->assertForbidden();
            $this->actingAs($user)->get(route('ntr.reports'))->assertForbidden();
        }
        // The head and the EC look; only officers record
        $this->actingAs($this->ec)->post(route('ntr.returns.store', $mda), ['year' => 2026, 'month' => 8, 'received_on' => '2026-12-01', 'collected' => 1, 'remitted' => 1])->assertForbidden();
    }

    public function test_returns_due_on_the_fifteenth_and_outstanding_periods(): void
    {
        $mda = $this->mda();
        $this->assertSame('2026-09-15', NtrMda::dueDate(2026, 8)->toDateString());
        // On 7 December: August, September and October are due; November is due on 15 December
        $this->assertSame([[2026, 8], [2026, 9], [2026, 10]], $mda->outstandingPeriods());
        $this->actingAs($this->officer)->get(route('ntr.mdas.index', ['show' => 'behind']))->assertOk()->assertSee('Ministry of Lands');

        $this->recordReturn($mda, 8);
        $this->assertSame([[2026, 9], [2026, 10]], $mda->fresh()->outstandingPeriods());

        // No second return for a period; none for a month not begun
        $this->actingAs($this->officer)->post(route('ntr.returns.store', $mda), ['year' => 2026, 'month' => 8, 'received_on' => '2026-12-01', 'collected' => 1, 'remitted' => 1])
            ->assertSessionHasErrors('month');

        // A quarterly MDA sends one return each quarter, for its last month
        $board = $this->mda(['name' => 'Water Board', 'abbreviation' => 'WB', 'kind' => 'board', 'frequency' => 'quarterly', 'returns_from' => '2026-04']);
        $this->assertSame([[2026, 6], [2026, 9]], $board->outstandingPeriods());
        $this->assertSame('Jul – Sep 2026', $board->periodLabel(2026, 9));
        $this->actingAs($this->officer)->post(route('ntr.returns.store', $board), ['year' => 2026, 'month' => 8, 'received_on' => '2026-12-01', 'collected' => 1, 'remitted' => 1])
            ->assertSessionHasErrors('month');

        // An MDA no longer collecting owes nothing
        $board->update(['is_active' => false]);
        $this->assertSame([], $board->fresh()->outstandingPeriods());
    }

    public function test_another_officer_checks_a_return_and_a_query_goes_back_to_the_desk_officer(): void
    {
        Notification::fake();
        $mda = $this->mda();
        $r = $this->recordReturn($mda, 8, ['remitted' => 900_000]);
        $this->assertSame(NtrReturnStatus::Received, $r->status);
        $this->assertEquals(100_000, $r->shortfall());

        // Not by the officer who recorded it
        $this->actingAs($this->officer)->post(route('ntr.returns.accept', $r))->assertSessionHasErrors('return');
        $this->assertSame(NtrReturnStatus::Received, $r->fresh()->status);

        $this->actingAs($this->officer2)->post(route('ntr.returns.query', $r), ['query_note' => 'Send the missing teller.'])->assertSessionHasNoErrors();
        $this->assertSame(NtrReturnStatus::Queried, $r->fresh()->status);
        Notification::assertSentTo([$this->officer, $this->head], OfficeNotice::class);

        // Corrected figures send it back to be checked; then another officer accepts it
        $this->actingAs($this->officer)->put(route('ntr.returns.update', $r), ['received_on' => '2026-12-02', 'collected' => 1_000_000, 'remitted' => 1_000_000])->assertSessionHasNoErrors();
        $this->assertSame(NtrReturnStatus::Received, $r->fresh()->status);
        $this->actingAs($this->officer2)->post(route('ntr.returns.accept', $r))->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(NtrReturnStatus::Accepted, $r->status);
        $this->assertSame($this->officer2->id, $r->checked_by);

        // An accepted return is not changed
        $this->actingAs($this->officer)->put(route('ntr.returns.update', $r), ['received_on' => '2026-12-02', 'collected' => 5, 'remitted' => 5])->assertSessionHasErrors('collected');

        // The head may check what an officer recorded
        $r2 = $this->recordReturn($mda, 9);
        $this->actingAs($this->head)->post(route('ntr.returns.accept', $r2))->assertSessionHasNoErrors();
        $this->assertSame(NtrReturnStatus::Accepted, $r2->fresh()->status);

        $this->actingAs($this->officer)->get(route('ntr.returns.index', ['status' => 'all']))->assertOk()->assertSee('Ministry of Lands');
        $this->assertNoticeLinksBuild();
    }

    public function test_a_reminder_letter_is_numbered_printed_and_closed_when_the_returns_come_in(): void
    {
        $mda = $this->mda();
        $this->actingAs($this->officer)->post(route('ntr.follow-ups.reminder', $mda), ['periods' => ['2026-09', '2026-10', '2026-11']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $letter = NtrFollowUp::sole();
        $this->assertStringContainsString('/NTRD/REM/2026/0001', $letter->number);
        $this->assertSame(['2026-09', '2026-10'], $letter->periods); // November is not yet due
        $this->assertSame('2026-12-21', $letter->follow_up_on->toDateString());

        $pdf = $this->actingAs($this->officer)->get(route('ntr.follow-ups.pdf', $letter));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->actingAs($this->staffA)->get(route('ntr.follow-ups.pdf', $letter))->assertNotFound();

        $this->recordReturn($mda, 9);
        $this->assertNull($letter->fresh()->done_at);
        $this->recordReturn($mda, 10);
        $this->assertNotNull($letter->fresh()->done_at);

        // Nothing outstanding but August: a letter for September only is refused
        $this->actingAs($this->officer)->post(route('ntr.follow-ups.reminder', $mda), ['periods' => ['2026-09']])->assertSessionHasErrors('periods');
    }

    public function test_the_follow_up_log(): void
    {
        $mda = $this->mda();
        $this->actingAs($this->officer)->post(route('ntr.follow-ups.store', $mda), [
            'kind' => 'call', 'happened_on' => '2026-12-07', 'subject' => 'Return not received', 'note' => 'Promised by Friday.', 'follow_up_on' => '2026-12-11',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('ntr.follow-ups.store', $mda), [
            'kind' => 'letter_in', 'happened_on' => '2026-12-07', 'subject' => 'Their letter', 'document_ref' => 'NO/SUCH/REF',
        ])->assertSessionHasErrors('document_ref');
        $f = NtrFollowUp::sole();

        $this->travelTo('2026-12-11 09:00');
        $this->assertTrue($f->fresh()->isDue());
        $this->actingAs($this->officer)->get(route('ntr.follow-ups.index', ['show' => 'due']))->assertOk()->assertSee('Return not received');
        $this->actingAs($this->officer)->post(route('ntr.follow-ups.close', $f), ['done_note' => 'Return received.'])->assertSessionHasNoErrors();
        $this->assertNotNull($f->fresh()->done_at);
        $this->actingAs($this->officer)->post(route('ntr.follow-ups.close', $f), [])->assertSessionHasErrors('done_note');
    }

    public function test_reports_and_exports(): void
    {
        $mda = $this->mda();
        $r = $this->recordReturn($mda, 8);
        $this->actingAs($this->officer2)->post(route('ntr.returns.accept', $r));
        foreach (['remittances', 'outstanding', 'follow-ups'] as $report) {
            $this->actingAs($this->head)->get(route('ntr.reports', $report))->assertOk();
        }
        $this->actingAs($this->head)->get(route('ntr.reports', 'outstanding'))->assertSee('Ministry of Lands');
        $this->actingAs($this->head)->get(route('ntr.reports', ['report' => 'remittances', 'export' => 'csv']))->assertOk();
        $this->actingAs($this->head)->get(route('ntr.reports', ['report' => 'remittances', 'export' => 'pdf']))->assertOk();
        $this->actingAs($this->head)->get(route('ntr.reports', 'nothing'))->assertNotFound();
    }

    public function test_reminders_for_mdas_behind_returns_to_check_and_follow_ups_due(): void
    {
        $mda = $this->mda();
        $this->recordReturn($mda, 8);
        $this->actingAs($this->officer)->post(route('ntr.follow-ups.store', $mda), [
            'kind' => 'call', 'happened_on' => '2026-12-07', 'subject' => 'Call again', 'follow_up_on' => '2026-12-07',
        ]);

        Notification::fake();
        $this->travelTo('2026-12-16 09:00'); // the day after returns fell due; the return has waited more than 5 working days
        $this->artisan('ntr:reminders')->assertSuccessful();
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'MDAs to follow up');
        Notification::assertSentTo($this->officer2, OfficeNotice::class, fn ($n) => $n->headline === 'Returns to check');
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'MDAs behind with returns');
        Notification::assertSentTo($this->head, OfficeNotice::class, fn ($n) => $n->headline === 'MDAs behind with returns');
        Notification::assertNotSentTo($this->staffA, OfficeNotice::class);
        $this->assertNoticeLinksBuild();
    }
}
