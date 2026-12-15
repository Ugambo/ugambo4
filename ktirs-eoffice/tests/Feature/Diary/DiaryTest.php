<?php

namespace Tests\Feature\Diary;

use App\Enums\Rank;
use App\Models\AppointmentRequest;
use App\Models\Committee;
use App\Models\DiaryEntry;
use App\Models\Meeting;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * The EC's office (the EC and their P.A.) keeps the EC's diary and visitors register; the ED's office
 * keeps the ED's. Staff ask either office for an appointment.
 */
class DiaryTest extends DocumentTestCase
{
    private User $paEc;

    private User $paEd;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 07:30')); // a Tuesday
        $this->paEc = $this->userOfRank(Rank::Staff, ['name' => 'PA to EC', 'pa_to_id' => $this->ec->id]);
        $this->paEd = $this->userOfRank(Rank::Staff, ['name' => 'PA to ED', 'pa_to_id' => $this->ed->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function told(User $user, string $headline): void
    {
        Notification::assertSentTo($user, OfficeNotice::class, fn (OfficeNotice $n) => str_contains($n->headline, $headline));
    }

    private function entry(array $data = []): DiaryEntry
    {
        $this->actingAs($this->paEc)->post(route('diary.store'), $data + [
            'kind' => 'meeting', 'title' => 'Review of the IGR returns', 'date' => '2026-12-09', 'from' => '10:00', 'to' => '11:00',
            'location' => 'Conference room', 'notes' => 'Bring the November figures.', 'attendees' => [$this->dirA->id],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return DiaryEntry::latest('id')->first();
    }

    public function test_the_office_books_moves_and_cancels_engagements_and_those_invited_are_told(): void
    {
        Notification::fake();
        $entry = $this->entry();
        $this->assertSame($this->ec->id, $entry->office_id);
        $this->assertSame('2026-12-09 10:00:00', $entry->starts_at->format('Y-m-d H:i:s'));
        $this->told($this->dirA, 'Invited: Review of the IGR returns');

        // Only the office keeps it; the ED's P.A. books into the ED's diary, not the EC's
        $this->actingAs($this->staffB)->get(route('diary.create'))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('diary.index'))->assertRedirect(route('diary.mine'));
        $this->actingAs($this->paEd)->post(route('diary.store'), ['office' => $this->ec->id, 'kind' => 'meeting', 'title' => 'Directorate review',
            'date' => '2026-12-09', 'from' => '10:00', 'to' => '11:00'])->assertSessionHasNoErrors();
        $this->assertSame($this->ed->id, DiaryEntry::latest('id')->first()->office_id, 'a P.A. cannot book into another office');
        $this->actingAs($this->paEd)->get(route('diary.entries.show', $entry))->assertForbidden();

        // Those invited see it, without the office's notes; others do not
        $this->actingAs($this->dirA)->get(route('diary.entries.show', $entry))->assertOk()->assertSee('Review of the IGR returns')->assertDontSee('Bring the November figures.');
        $this->actingAs($this->dirA)->get(route('diary.mine'))->assertOk()->assertSee('Review of the IGR returns');
        $this->actingAs($this->staffB)->get(route('diary.entries.show', $entry))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('diary.entries.cancel', $entry), ['reason' => 'No.'])->assertForbidden();

        // A clash is refused unless the office books it anyway
        $this->actingAs($this->paEc)->post(route('diary.store'), ['kind' => 'appointment', 'title' => 'Visit by the bank', 'date' => '2026-12-09', 'from' => '10:30', 'to' => '11:30'])
            ->assertSessionHasErrors('starts_at');
        $this->actingAs($this->paEc)->post(route('diary.store'), ['kind' => 'appointment', 'title' => 'Visit by the bank', 'date' => '2026-12-09', 'from' => '10:30', 'to' => '11:30', 'anyway' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->paEc)->post(route('diary.store'), ['kind' => 'appointment', 'title' => 'Backwards', 'date' => '2026-12-09', 'from' => '12:00', 'to' => '11:00'])
            ->assertSessionHasErrors('ends_at');

        // Moved, with someone added and someone dropped: each is told
        $this->actingAs($this->paEc)->put(route('diary.entries.update', $entry), ['kind' => 'meeting', 'title' => 'Review of the IGR returns', 'date' => '2026-12-09',
            'from' => '14:00', 'to' => '15:00', 'location' => 'Conference room', 'attendees' => [$this->dirA->id, $this->dirB->id]])->assertSessionHasNoErrors();
        $this->told($this->dirA, 'Moved: Review of the IGR returns');
        $this->told($this->dirB, 'Invited: Review of the IGR returns');
        $this->actingAs($this->paEc)->put(route('diary.entries.update', $entry), ['kind' => 'meeting', 'title' => 'Review of the IGR returns', 'date' => '2026-12-09',
            'from' => '14:00', 'to' => '15:00', 'location' => 'Conference room', 'attendees' => [$this->dirB->id]])->assertSessionHasNoErrors();
        $this->told($this->dirA, 'No longer needed');

        // Time away, whole days; the week shows it with the committee meetings the EC is called to
        $this->actingAs($this->paEc)->post(route('diary.store'), ['kind' => 'away', 'title' => 'Joint Tax Board meeting', 'date' => '2026-12-14', 'until' => '2026-12-15', 'location' => 'Abuja'])
            ->assertSessionHasNoErrors();
        $away = DiaryEntry::where('kind', 'away')->sole();
        $this->assertSame(['2026-12-14 00:00', '2026-12-16 00:00'], [$away->starts_at->format('Y-m-d H:i'), $away->ends_at->format('Y-m-d H:i')]);
        $this->assertSame('Mon 14 Dec – Tue 15 Dec 2026', $away->when());
        $committee = Committee::create(['name' => 'Executive Management Committee', 'code' => 'EMC', 'chair_id' => $this->ec->id, 'secretary_id' => $this->paEc->id, 'created_by' => $this->paEc->id]);
        Meeting::create(['number' => 'KTIRS/EMC/MTG/2026/0001', 'committee_id' => $committee->id, 'title' => 'EMC December meeting', 'starts_at' => '2026-12-15 10:00',
            'venue' => 'Board room', 'status' => 'called', 'chaired_by' => $this->ec->id, 'created_by' => $this->paEc->id]);
        $this->actingAs($this->paEc)->get(route('diary.index', ['week' => '2026-12-14']))->assertOk()
            ->assertSee('Joint Tax Board meeting')->assertSee('EMC December meeting')->assertSee('Committee meeting');
        $this->actingAs($this->paEc)->post(route('diary.store'), ['kind' => 'meeting', 'title' => 'Clashes with the EMC', 'date' => '2026-12-15', 'from' => '10:30', 'to' => '11:00'])
            ->assertSessionHasErrors('starts_at');

        // The EC may change the ED's diary as well, and so may the EC's P.A. for them; the ED and their P.A. are told.
        // The ED's P.A. and the ED may not cross over into the EC's diary
        $this->actingAs($this->ec)->get(route('diary.index', ['office' => $this->ed->id]))->assertOk()->assertSee('Directorate review')->assertSee('Add to the diary');
        $this->actingAs($this->ec)->post(route('diary.store', ['office' => $this->ed->id]), ['kind' => 'meeting', 'title' => 'Into the ED diary', 'date' => '2026-12-09', 'from' => '16:00', 'to' => '17:00'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $intoEd = DiaryEntry::where('title', 'Into the ED diary')->sole();
        $this->assertSame($this->ed->id, $intoEd->office_id);
        $this->told($this->ed, 'Added to the diary: Into the ED diary');
        $this->told($this->paEd, 'Added to the diary: Into the ED diary');
        $this->actingAs($this->ec)->post(route('diary.entries.cancel', $intoEd), ['reason' => 'Not needed.'])->assertSessionHasNoErrors();
        $this->told($this->paEd, 'Cancelled in the diary: Into the ED diary');
        $this->actingAs($this->paEc)->get(route('diary.index', ['office' => $this->ed->id]))->assertOk()->assertSee('Add to the diary');
        $this->actingAs($this->paEc)->post(route('diary.store', ['office' => $this->ed->id]), ['kind' => 'meeting', 'title' => 'Booked by the EC office', 'date' => '2026-12-09', 'from' => '16:00', 'to' => '17:00'])
            ->assertSessionHasNoErrors();
        $byPa = DiaryEntry::where('office_id', $this->ed->id)->where('title', 'Booked by the EC office')->sole();
        $this->told($this->ed, 'Added to the diary: Booked by the EC office');
        Notification::assertSentTo($this->ed, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'PA to EC (for the Executive Chairman) added'));
        $this->actingAs($this->paEc)->put(route('diary.entries.update', $byPa), ['kind' => 'meeting', 'title' => 'Booked by the EC office', 'date' => '2026-12-09', 'from' => '17:00', 'to' => '17:30'])
            ->assertSessionHasNoErrors();
        $this->told($this->paEd, 'Changed in the diary: Booked by the EC office');
        $this->actingAs($this->paEc)->post(route('diary.entries.cancel', $byPa), ['reason' => 'The EC no longer needs it.'])->assertSessionHasNoErrors();
        $this->told($this->ed, 'Cancelled in the diary: Booked by the EC office');
        $this->actingAs($this->paEd)->post(route('diary.store', ['office' => $this->ec->id]), ['kind' => 'meeting', 'title' => 'P.A. crossing over', 'date' => '2026-12-09', 'from' => '16:00', 'to' => '17:00']);
        $this->assertFalse(DiaryEntry::where('office_id', $this->ec->id)->where('title', 'P.A. crossing over')->exists());
        $this->actingAs($this->ed)->get(route('diary.index', ['office' => $this->ec->id]))->assertOk()->assertDontSee('Review of the IGR returns');

        // The day's programme; held only once it has started; cancelled with a reason, and they are told
        $this->actingAs($this->paEc)->get(route('diary.programme', ['date' => '2026-12-09']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->paEc)->post(route('diary.entries.held', $entry))->assertSessionHasErrors('status');
        $this->actingAs($this->paEc)->post(route('diary.entries.cancel', $entry), ['reason' => 'The EC is called to Government House.'])->assertSessionHasNoErrors();
        $this->assertSame(DiaryEntry::CANCELLED, $entry->fresh()->status);
        $this->told($this->dirB, 'Cancelled: Review of the IGR returns');
        $this->actingAs($this->paEc)->get(route('diary.entries.edit', $entry))->assertForbidden();
    }

    public function test_staff_ask_for_appointments_and_the_office_books_or_declines(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->get(route('diary.mine'))->assertOk()->assertSee('Ask for an appointment')->assertSee('Office of the Executive Chairman');
        $this->actingAs($this->staffA)->post(route('diary.requests.store'), ['office_id' => $this->ec->id, 'subject' => 'Study leave', 'purpose' => 'To discuss study leave.',
            'preferred_on' => '2026-12-10', 'preferred_time' => 'afternoon', 'minutes' => 30])->assertSessionHasNoErrors();
        $request = AppointmentRequest::sole();
        $this->told($this->paEc, 'Appointment request: Staff A');
        $this->actingAs($this->ec)->post(route('diary.requests.store'), ['office_id' => $this->ec->id, 'subject' => 'x', 'purpose' => 'y'])->assertSessionHasErrors('office_id');
        $this->actingAs($this->staffA)->post(route('diary.requests.store'), ['office_id' => $this->dirA->id, 'subject' => 'x', 'purpose' => 'y'])->assertSessionHasErrors('office_id');

        // The office sees it, suggested for the afternoon; another office may not answer it
        $this->actingAs($this->paEc)->get(route('diary.requests.index'))->assertOk()->assertSee('Study leave')->assertSee('value="14:00"', false);
        $this->actingAs($this->paEd)->post(route('diary.requests.book', $request), ['date' => '2026-12-10', 'from' => '14:00', 'to' => '14:30'])->assertForbidden();
        $this->actingAs($this->paEc)->post(route('diary.requests.book', $request), ['date' => '2026-12-10', 'from' => '14:00', 'to' => '14:30', 'response' => 'Bring your admission letter.'])
            ->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame(AppointmentRequest::BOOKED, $request->status);
        $this->assertSame([$this->staffA->id], $request->entry->attendees->pluck('id')->all());
        $this->assertSame('appointment', $request->entry->kind);
        $this->told($this->staffA, 'Appointment booked: Thu 10 Dec 2026, 14:00–14:30');
        $this->actingAs($this->staffA)->get(route('diary.entries.show', $request->entry))->assertOk()->assertSee('Study leave');
        $this->actingAs($this->paEc)->post(route('diary.requests.decline', $request), ['response' => 'No.'])->assertSessionHasErrors('status');

        // Declined with a reason; withdrawn by the one who asked, only
        $this->actingAs($this->staffB)->post(route('diary.requests.store'), ['office_id' => $this->ed->id, 'subject' => 'Transfer', 'purpose' => 'A transfer.'])->assertSessionHasNoErrors();
        $transfer = AppointmentRequest::latest('id')->first();
        $this->actingAs($this->paEd)->post(route('diary.requests.decline', $transfer), ['response' => 'Please see HR first.'])->assertSessionHasNoErrors();
        $this->told($this->staffB, 'Appointment not booked');
        $this->actingAs($this->staffB)->post(route('diary.requests.store'), ['office_id' => $this->ed->id, 'subject' => 'Leave', 'purpose' => 'Leave.'])->assertSessionHasNoErrors();
        $leave = AppointmentRequest::latest('id')->first();
        $this->actingAs($this->staffA)->post(route('diary.requests.withdraw', $leave))->assertForbidden();
        $this->actingAs($this->staffB)->post(route('diary.requests.withdraw', $leave))->assertSessionHasNoErrors();
        $this->assertSame(AppointmentRequest::WITHDRAWN, $leave->fresh()->status);
        $this->actingAs($this->staffB)->get(route('diary.mine'))->assertOk()->assertSee('Declined')->assertSee('Please see HR first.')->assertSee('Withdrawn');
    }

    public function test_visitors_are_signed_in_seen_sent_on_and_signed_out(): void
    {
        Notification::fake();
        $entry = $this->entry(['kind' => 'appointment', 'title' => 'Courtesy visit', 'date' => '2026-12-08', 'from' => '10:00', 'to' => '10:30', 'attendees' => []]);
        $this->actingAs($this->paEc)->get(route('diary.visitors.index'))->assertOk()->assertSee('Expected today')->assertSee('Courtesy visit');
        $this->actingAs($this->paEc)->post(route('diary.visitors.store'), ['name' => 'Alhaji Sule', 'organisation' => 'Traders Association', 'purpose' => 'Courtesy visit', 'diary_entry_id' => $entry->id])
            ->assertSessionHasNoErrors();
        $visitor = Visitor::sole();
        $this->assertSame($entry->id, $visitor->diary_entry_id);
        $this->told($this->ec, 'Visitor waiting: Alhaji Sule');
        $this->actingAs($this->staffB)->get(route('diary.visitors.index'))->assertForbidden();
        $this->actingAs($this->paEd)->post(route('diary.visitors.outcome', $visitor), ['outcome' => 'seen'])->assertForbidden();

        // Sent to an officer: one must be chosen, and they are told
        $this->actingAs($this->paEc)->post(route('diary.visitors.outcome', $visitor), ['outcome' => 'referred'])->assertSessionHasErrors('referred_to');
        $this->actingAs($this->paEc)->post(route('diary.visitors.outcome', $visitor), ['outcome' => 'referred', 'referred_to' => $this->dirB->id, 'note' => 'About an assessment.'])
            ->assertSessionHasNoErrors();
        $this->told($this->dirB, 'Visitor sent to you: Alhaji Sule');
        $this->assertSame('Sent to Director B', $visitor->fresh()->outcomeLabel());
        $this->actingAs($this->paEc)->post(route('diary.visitors.out', $visitor))->assertSessionHasNoErrors();
        $this->assertNotNull($visitor->fresh()->left_at);
        $this->actingAs($this->paEc)->post(route('diary.visitors.out', $visitor))->assertSessionHasErrors('visitor');

        // Registry's front desk signs visitors in for any office (the principal and the P.A.s are told) and out; the office records what happened
        $registry = $this->userOfRank(Rank::Staff, ['name' => 'Front Desk'])->assignRole(Roles::REGISTRY);
        $this->actingAs($this->staffB)->get(route('diary.front-desk'))->assertForbidden();
        $this->actingAs($registry)->get(route('diary.front-desk'))->assertOk()->assertSee('Alhaji Sule');
        $this->actingAs($registry)->post(route('diary.front-desk.store'), ['name' => 'Mallam Bello', 'purpose' => 'Delivery'])->assertSessionHasErrors('office_id');
        $this->actingAs($registry)->post(route('diary.front-desk.store'), ['office_id' => $this->ed->id, 'name' => 'Mallam Bello', 'organisation' => 'Sample Ltd', 'purpose' => 'Delivery of documents'])
            ->assertSessionHasNoErrors();
        $atDesk = Visitor::where('name', 'Mallam Bello')->sole();
        $this->assertSame($this->ed->id, $atDesk->office_id);
        Notification::assertSentTo($this->ed, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'waiting at the front desk'));
        $this->told($this->paEd, 'Visitor at the front desk: Mallam Bello');
        $this->actingAs($registry)->post(route('diary.visitors.outcome', $atDesk), ['outcome' => 'seen'])->assertForbidden();
        $this->actingAs($this->paEd)->get(route('diary.visitors.index'))->assertOk()->assertSee('Mallam Bello')->assertSee('front desk');
        $this->actingAs($this->paEd)->post(route('diary.visitors.outcome', $atDesk), ['outcome' => 'seen'])->assertSessionHasNoErrors();
        $this->actingAs($registry)->post(route('diary.visitors.out', $atDesk))->assertSessionHasNoErrors();
        $this->assertNotNull($atDesk->fresh()->left_at);
        $this->actingAs($registry)->get(route('diary.visitors.index'))->assertForbidden(); // the office's own register stays the office's

        // The register by day and by search
        $this->actingAs($this->paEc)->get(route('diary.visitors.index', ['date' => '2026-12-07']))->assertOk()->assertDontSee('Alhaji Sule');
        $this->actingAs($this->paEc)->get(route('diary.visitors.index', ['q' => 'Traders']))->assertOk()->assertSee('Alhaji Sule');
    }

    public function test_the_morning_programme_reports_and_dashboard(): void
    {
        Notification::fake();
        $this->entry(['date' => '2026-12-08']);
        $this->actingAs($this->staffA)->post(route('diary.requests.store'), ['office_id' => $this->ec->id, 'subject' => 'Study leave', 'purpose' => 'To discuss study leave.']);
        AppointmentRequest::query()->update(['created_at' => '2026-12-03 15:00:00']); // three working days ago

        $this->artisan('diary:programme')->assertSuccessful();
        Notification::assertSentTo($this->ec, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Your programme today: 10:00 Review of the IGR returns'));
        Notification::assertSentTo($this->paEc, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Today in the Office of the Executive Chairman')
            && str_contains($n->detail, '1 appointment request waiting'));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'You are expected at: 10:00 Review of the IGR returns'));
        Notification::assertNotSentTo($this->ec, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'appointment request'));

        // At the weekend, nothing
        Notification::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-12 07:10'));
        $this->artisan('diary:programme')->assertSuccessful();
        Notification::assertNothingSent();
        Carbon::setTestNow(Carbon::parse('2026-12-08 08:00'));

        // Reports: the offices, and the EC for all; not for staff
        Visitor::create(['office_id' => $this->ec->id, 'name' => 'A visitor', 'purpose' => 'Delivery', 'arrived_at' => now(), 'outcome' => 'seen', 'logged_by' => $this->paEc->id]);
        $this->actingAs($this->paEc)->get(route('diary.reports'))->assertOk()->assertSee('A visitor');
        $this->actingAs($this->paEc)->get(route('diary.reports', ['report' => 'engagements']))->assertOk()->assertSee('Office of the Executive Chairman');
        $this->actingAs($this->paEc)->get(route('diary.reports', ['report' => 'requests', 'export' => 'csv']))->assertOk()->assertDownload();
        $this->actingAs($this->ec)->get(route('diary.reports', ['report' => 'engagements']))->assertOk()->assertSee('All offices');
        $this->actingAs($this->staffA)->get(route('diary.reports'))->assertForbidden();

        // The dashboard: today in the office; the engagements staff are expected at; the sidebar
        $this->actingAs($this->paEc)->get(route('dashboard'))->assertOk()->assertSee('Today in the Office of the Executive Chairman')->assertSee('Review of the IGR returns');
        $this->actingAs($this->dirA)->get(route('dashboard'))->assertOk()->assertSee('Your appointments')->assertSee('Review of the IGR returns');
        $this->actingAs($this->dirB)->get(route('dashboard'))->assertOk()->assertDontSee('Your appointments');
    }
}
