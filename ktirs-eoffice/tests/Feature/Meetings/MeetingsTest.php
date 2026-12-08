<?php

namespace Tests\Feature\Meetings;

use App\Enums\MeetingStatus;
use App\Models\AgendaItem;
use App\Models\Committee;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\OfficeFile;
use App\Notifications\OfficeNotice;
use App\Services\Files\FileService;
use App\Services\Meetings\MeetingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate A's management meeting: Director A chairs, Staff A is secretary, HOD A and Staff A2 are
 * members. Staff B is in another directorate: given an action point, they see it but not the meeting.
 */
class MeetingsTest extends DocumentTestCase
{
    private OfficeFile $file;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00')); // a Monday
        $this->file = app(FileService::class)->open(['title' => 'Directorate A management meetings', 'category' => 'subject', 'classification' => 'restricted',
            'directorate_id' => $this->a->id, 'custodian_id' => $this->dirA->id], $this->dirA);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function committee(): Committee
    {
        $this->actingAs($this->dirA)->post(route('meetings.committees.store'), [
            'name' => 'Directorate A management meeting', 'code' => 'dam', 'chair_id' => $this->dirA->id, 'secretary_id' => $this->staffA->id,
            'member_ids' => [$this->hodA->id, $this->staffA2->id], 'file_id' => $this->file->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Committee::where('code', 'DAM')->sole();
    }

    public function test_a_meeting_is_called_held_minuted_approved_filed_and_followed_up(): void
    {
        Notification::fake();
        $committee = $this->committee();
        $this->assertSame([$this->hodA->id, $this->staffA2->id], $committee->members->pluck('id')->sort()->values()->all());

        // The secretary prepares the meeting; nobody else sees it yet
        $this->actingAs($this->staffA)->post(route('meetings.store'), ['committee_id' => $committee->id, 'title' => '', 'starts_at' => '2026-12-10 10:00', 'venue' => 'Conference room'])
            ->assertRedirect();
        $meeting = Meeting::sole();
        $this->assertSame('KTIRS/DAM/MTG/2026/0001', $meeting->number);
        $this->assertSame(4, $meeting->attendees()->count());
        $this->assertSame([MeetingService::AOB], $meeting->items()->pluck('title')->all());
        $this->actingAs($this->hodA)->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('meetings.notice', $meeting))->assertSessionHasErrors('notice');

        $this->actingAs($this->staffA)->post(route('meetings.items.store', $meeting), [
            'title' => 'Revenue performance for November', 'presenter_id' => $this->hodA->id, 'papers' => [UploadedFile::fake()->create('november.pdf', 30, 'application/pdf')],
        ])->assertRedirect();
        $this->actingAs($this->staffA)->post(route('meetings.notice', $meeting))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(MeetingStatus::Called, $meeting->fresh()->status);
        Notification::assertSentTo($this->hodA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Notice of meeting'));
        $this->actingAs($this->hodA)->get(route('meetings.notice-pdf', $meeting))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Members propose items; the secretary decides; outsiders see nothing
        $this->actingAs($this->hodA)->post(route('meetings.items.store', $meeting), ['title' => 'Staff training plan'])->assertRedirect();
        $this->actingAs($this->staffA2)->post(route('meetings.items.store', $meeting), ['title' => 'New printers'])->assertRedirect();
        $this->assertSame(2, AgendaItem::where('status', AgendaItem::PROPOSED)->count());
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Item proposed'));
        $training = AgendaItem::where('title', 'Staff training plan')->sole();
        $printers = AgendaItem::where('title', 'New printers')->sole();
        $this->actingAs($this->hodA)->post(route('meetings.items.decide', [$meeting, $training]), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('meetings.items.decide', [$meeting, $training]), ['decision' => 'accept'])->assertRedirect();
        $this->actingAs($this->staffA)->post(route('meetings.items.decide', [$meeting, $printers]), ['decision' => 'decline'])->assertSessionHasErrors('decline_reason');
        $this->actingAs($this->staffA)->post(route('meetings.items.decide', [$meeting, $printers]), ['decision' => 'decline', 'decline_reason' => 'For ICT, not this meeting.'])->assertRedirect();
        Notification::assertSentTo($this->staffA2, OfficeNotice::class, fn ($n) => $n->headline === 'Not on the agenda: New printers');
        $this->assertSame(['Revenue performance for November', 'Staff training plan', MeetingService::AOB], $meeting->items()->pluck('title')->all());
        $this->actingAs($this->staffB)->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs($this->staffA2)->get(route('meetings.show', $meeting))->assertOk()->assertSee('Staff training plan')->assertDontSee('Send the notice');
        $this->actingAs($this->ec)->get(route('meetings.show', $meeting))->assertOk();
        $paper = AgendaItem::where('title', 'Revenue performance for November')->sole();
        $this->actingAs($this->staffA2)->get(route('meetings.items.attachment', [$meeting, $paper, $paper->attachments()->sole()]))->assertOk();

        // Held: attendance, minutes, action points
        $this->actingAs($this->staffA)->post(route('meetings.held', $meeting))->assertSessionHasErrors('held');
        Carbon::setTestNow(Carbon::parse('2026-12-10 13:00'));
        $this->actingAs($this->staffA)->post(route('meetings.held', $meeting))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->hodA)->post(route('meetings.items.store', $meeting), ['title' => 'Late item'])->assertSessionHasErrors('title');
        $this->actingAs($this->staffA)->post(route('meetings.send', $meeting))->assertSessionHasErrors('send');
        $this->actingAs($this->staffA)->post(route('meetings.attendance', $meeting), ['attendance' => [
            $this->dirA->id => 'present', $this->staffA->id => 'present', $this->hodA->id => 'present', $this->staffA2->id => 'apology',
        ], 'chaired_by' => $this->staffA2->id])->assertSessionHasErrors('chaired_by');
        $this->actingAs($this->staffA)->post(route('meetings.attendance', $meeting), ['attendance' => [
            $this->dirA->id => 'present', $this->staffA->id => 'present', $this->hodA->id => 'present', $this->staffA2->id => 'apology',
        ], 'chaired_by' => $this->dirA->id])->assertRedirect()->assertSessionHasNoErrors();
        $items = $meeting->items()->get()->keyBy('title');
        $this->actingAs($this->staffA)->post(route('meetings.minutes', $meeting), ['items' => [
            $items['Revenue performance for November']->id => ['minutes' => 'Collections were 92% of the target.', 'decision' => 'Area offices below 80% to explain in writing.'],
            $items['Staff training plan']->id => ['minutes' => 'The plan was presented.', 'decision' => 'Approved.'],
        ]])->assertRedirect();
        $this->actingAs($this->staffA)->post(route('meetings.actions.store', $meeting), [
            'description' => 'Write to the area offices below 80% for an explanation', 'owner_id' => $this->staffB->id, 'due_on' => '2026-12-18',
            'agenda_item_id' => $items['Revenue performance for November']->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->post(route('meetings.actions.store', $meeting), [
            'description' => 'Send the training plan to HR', 'owner_id' => $this->hodA->id, 'due_on' => '2026-12-14',
        ])->assertRedirect();
        Notification::assertNotSentTo($this->staffB, OfficeNotice::class);

        // To the chair, back with a correction, then approved and filed
        $this->actingAs($this->staffA)->post(route('meetings.send', $meeting))->assertRedirect()->assertSessionHasNoErrors();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Minutes for your approval'));
        $this->actingAs($this->staffA)->post(route('meetings.approve', $meeting))->assertForbidden();
        $this->actingAs($this->staffA2)->get(route('meetings.minutes-pdf', $meeting))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('meetings.return', $meeting), ['return_note' => 'Say which offices are below 80%.'])->assertRedirect();
        $this->assertSame(MeetingStatus::Held, $meeting->fresh()->status);
        $this->actingAs($this->staffA)->post(route('meetings.send', $meeting))->assertRedirect();
        $this->actingAs($this->dirA)->post(route('meetings.approve', $meeting))->assertRedirect()->assertSessionHasNoErrors();
        $meeting->refresh();
        $this->assertSame(MeetingStatus::Approved, $meeting->status);
        $this->assertSame($this->file->id, $meeting->fileItem->file_id);
        $this->assertSame('application/pdf', $meeting->fileItem->attachments()->sole()->mime);
        Notification::assertSentTo($this->staffB, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Action point for you'));
        Notification::assertSentTo($this->staffA2, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Minutes approved'));
        $this->actingAs($this->staffA2)->get(route('meetings.minutes-pdf', $meeting))->assertOk()->assertHeader('content-type', 'application/pdf');

        // The owner sees the action point (and the decision), not the meeting; records it done; the secretary reopens it
        $action = MeetingAction::where('owner_id', $this->staffB->id)->sole();
        $this->actingAs($this->staffB)->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('meetings.actions.show', $action))->assertOk()->assertSee('Area offices below 80% to explain in writing.');
        $this->actingAs($this->staffB)->get(route('meetings.actions.index'))->assertOk()->assertSee('Write to the area offices');
        $this->actingAs($this->staffA2)->post(route('meetings.actions.done', $action), ['note' => 'Done'])->assertForbidden();
        $this->actingAs($this->staffB)->post(route('meetings.actions.progress', $action), ['body' => 'Letters drafted.'])->assertRedirect();
        $this->actingAs($this->staffB)->post(route('meetings.actions.done', $action), ['note' => 'Letters sent to 3 offices.'])->assertRedirect();
        $this->assertTrue($action->fresh()->isDone());
        $this->assertTrue($action->fresh()->doneOnTime());
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Action point done'));
        $this->actingAs($this->staffB)->post(route('meetings.actions.reopen', $action), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('meetings.actions.reopen', $action), ['reason' => 'Two offices have not replied.', 'due_on' => '2026-12-22'])->assertRedirect();
        $this->assertFalse($action->fresh()->isDone());
        $this->assertSame(['update', 'done', 'reopened'], $action->updates()->pluck('kind')->all());

        // The next meeting confirms these minutes and lists the open action points as matters arising
        $this->actingAs($this->staffA)->post(route('meetings.store'), ['committee_id' => $committee->id, 'starts_at' => '2027-01-14 10:00', 'venue' => 'Conference room'])->assertRedirect();
        $next = Meeting::latest('id')->first();
        $this->assertSame('KTIRS/DAM/MTG/2026/0002', $next->number);
        $this->assertSame(['Confirmation of the minutes of the last meeting (10 Dec 2026)', 'Matters arising', MeetingService::AOB], $next->items()->pluck('title')->all());
        $this->actingAs($this->staffA)->get(route('meetings.show', $next))->assertOk()->assertSee('Matters arising: action points still open')->assertSee('Write to the area offices');
    }

    public function test_committees_are_set_up_by_directors_and_kept_by_those_who_run_them(): void
    {
        $this->actingAs($this->staffA)->get(route('meetings.committees.create'))->assertForbidden();
        $this->actingAs($this->dirB)->post(route('meetings.committees.store'), [
            'name' => 'Someone else\'s', 'code' => 'SE', 'chair_id' => $this->dirA->id, 'secretary_id' => $this->staffA->id, 'file_id' => $this->file->id,
        ])->assertSessionHasErrors('chair_id');
        config(['eoffice.require_file' => '1']);
        $this->actingAs($this->dirA)->post(route('meetings.committees.store'), [
            'name' => 'No file', 'code' => 'NF', 'chair_id' => $this->dirA->id, 'secretary_id' => $this->staffA->id,
        ])->assertSessionHasErrors('file_id');
        $committee = $this->committee();
        $this->actingAs($this->dirA)->post(route('meetings.committees.store'), [
            'name' => 'Another', 'code' => 'DAM', 'chair_id' => $this->dirA->id, 'secretary_id' => $this->staffA->id, 'file_id' => $this->file->id,
        ])->assertSessionHasErrors('code');
        $this->actingAs($this->staffA)->get(route('meetings.committees.edit', $committee))->assertOk();
        $this->actingAs($this->hodA)->get(route('meetings.committees.edit', $committee))->assertForbidden();
        $this->actingAs($this->hodA)->get(route('meetings.committees.index'))->assertOk()->assertSee('Directorate A management meeting');
        $this->actingAs($this->staffB)->get(route('meetings.committees.index'))->assertOk()->assertDontSee('Directorate A management meeting');
        $this->actingAs($this->hodA)->get(route('meetings.create'))->assertForbidden();
        $this->actingAs($this->staffA)->put(route('meetings.committees.update', $committee), [
            'name' => $committee->name, 'code' => 'DAM', 'chair_id' => $this->dirA->id, 'secretary_id' => $this->staffA->id,
            'member_ids' => [$this->hodA->id], 'file_id' => $this->file->id, 'is_active' => '0',
        ])->assertRedirect();
        $this->assertFalse($committee->fresh()->is_active);
        $this->assertSame([$this->hodA->id], $committee->fresh()->members->pluck('id')->all());
        $this->actingAs($this->staffA)->post(route('meetings.store'), ['committee_id' => $committee->id, 'starts_at' => '2026-12-10 10:00', 'venue' => 'Room'])
            ->assertSessionHasErrors('committee_id');
    }

    public function test_reminders_reports_and_late_minutes(): void
    {
        Notification::fake();
        $committee = $this->committee();
        $service = app(MeetingService::class);
        $meeting = $service->create($committee, ['title' => '', 'starts_at' => '2026-12-08 10:00', 'venue' => 'Room'], $this->staffA);
        $service->addItem($meeting, ['title' => 'Budget'], null, $this->staffA);
        $service->sendNotice($meeting, $this->staffA);

        // The day before: everyone on the list is reminded
        $this->artisan('meetings:reminders')->assertSuccessful();
        Notification::assertSentTo($this->hodA, OfficeNotice::class, fn ($n) => $n->headline === 'Meetings: reminder' && str_contains($n->detail, 'Meeting coming up'));

        Carbon::setTestNow(Carbon::parse('2026-12-08 12:00'));
        $service->markHeld($meeting, $this->staffA);
        $service->recordAttendance($meeting->fresh(), [$this->dirA->id => 'present', $this->staffA->id => 'present', $this->hodA->id => 'absent', $this->staffA2->id => 'present'], $this->dirA->id, $this->staffA);
        $service->saveMinutes($meeting->fresh(), [$meeting->items()->where('title', 'Budget')->value('id') => ['decision' => 'Noted.']], $this->staffA);
        $service->addAction($meeting->fresh(), ['description' => 'Revise the budget', 'owner_id' => $this->hodA->id, 'due_on' => '2026-12-11'], $this->staffA);

        // Minutes not sent a week later are late
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00'));
        $this->assertTrue($meeting->fresh()->minutesLate());
        Notification::fake();
        $this->artisan('meetings:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Minutes not yet sent for approval'));

        $service->sendMinutes($meeting->fresh(), $this->staffA);
        $service->approveMinutes($meeting->fresh(), $this->dirA);

        // Overdue action points: the owner, and on Mondays the chair and the secretary
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00')); // Monday
        Notification::fake();
        $this->artisan('meetings:reminders')->assertSuccessful();
        Notification::assertSentTo($this->hodA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Your action points overdue: Revise the budget'));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Action points overdue in your committees: Directorate A management meeting: 1'));

        // Reports: for those who run committees (and the EC)
        $this->actingAs($this->dirA)->get(route('meetings.reports'))->assertOk()->assertSee('Directorate A management meeting');
        $this->actingAs($this->dirA)->get(route('meetings.reports', ['report' => 'owners']))->assertOk()->assertSee('HOD A');
        $this->actingAs($this->dirA)->get(route('meetings.reports', ['report' => 'open', 'export' => 'csv']))->assertOk()->assertDownload();
        $this->actingAs($this->ec)->get(route('meetings.reports'))->assertOk();
        $this->actingAs($this->hodA)->get(route('meetings.reports'))->assertForbidden();

        // The dashboard and the sidebar show the overdue action point
        $this->actingAs($this->hodA)->get(route('dashboard'))->assertOk()->assertSee('Your action points')->assertSee('1 overdue');
    }
}
