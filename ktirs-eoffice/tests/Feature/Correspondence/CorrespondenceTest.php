<?php

namespace Tests\Feature\Correspondence;

use App\Enums\DocumentType;
use App\Enums\Rank;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\ReplyTracker;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Correspondence\CorrespondenceService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Registry\RegistryTestCase;

/**
 * The EC's office (the EC and their P.A.) follows up the reply to a letter minuted down to Director A;
 * the ED's office (the ED and their P.A.) waits for the reply to Director A's letter.
 */
class CorrespondenceTest extends RegistryTestCase
{
    private User $paEc;

    private User $paEd;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00')); // a Monday
        $this->paEc = $this->userOfRank(Rank::Staff, ['name' => 'PA to EC', 'pa_to_id' => $this->ec->id]);
        $this->paEd = $this->userOfRank(Rank::Staff, ['name' => 'PA to ED', 'pa_to_id' => $this->ed->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Director A writes the reply, approves it and sends it for dispatch; Registry dispatches it. */
    private function replyTo(Document $letter, User $author): Document
    {
        $reply = $this->sent($author, $this->dirA, [
            'type' => DocumentType::Outgoing, 'subject' => $letter->subject, 'external_party' => $letter->external_party, 'related_document_id' => $letter->id,
            'meta' => ['recipient_name' => 'The Zonal Coordinator', 'recipient_organisation' => $letter->external_party, 'recipient_address' => 'Katsina'],
        ]);
        $this->flow()->approve($reply, $this->dirA, $this->dirA, 'Approved.', null, 'password');
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $reply->fresh()), ['minute' => 'By hand.'])->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', Dispatch::where('document_id', $reply->id)->sole()), ['method' => 'hand', 'dispatched_at' => now()->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();

        return $reply->fresh();
    }

    public function test_the_ec_office_follows_up_a_reply_until_it_is_dispatched(): void
    {
        Notification::fake();
        $letter = $this->logLetter();
        $this->flow()->forward($letter->fresh(), $this->ec, $this->ec, $this->dirA, 'Director A, please reply.');
        $this->assertSame($this->ec->id, $letter->fresh()->office_id);

        // The office offers to follow it up; others may not
        $this->actingAs($this->paEc)->get(route('documents.show', $letter))->assertOk()->assertSee('Does it need a reply?');
        $this->actingAs($this->dirA)->get(route('documents.show', $letter))->assertOk()->assertDontSee('Does it need a reply?');
        $this->actingAs($this->dirA)->post(route('correspondence.store', $letter), ['due_on' => '2026-12-18', 'officer_id' => $this->dirA->id])->assertForbidden();
        $this->actingAs($this->paEd)->post(route('correspondence.store', $letter), ['due_on' => '2026-12-18', 'officer_id' => $this->dirA->id])->assertForbidden();
        $this->assertSame('2026-12-21', CorrespondenceService::defaultDue($letter->fresh())->toDateString(), '10 working days from receipt');
        $this->assertSame($this->dirA->id, CorrespondenceService::defaultOfficer($letter->fresh())->id, 'whoever holds the letter');

        $this->actingAs($this->paEc)->post(route('correspondence.store', $letter), ['due_on' => '2026-12-04', 'officer_id' => $this->dirA->id])->assertSessionHasErrors('due_on');
        $this->actingAs($this->paEc)->post(route('correspondence.store', $letter), ['due_on' => '2026-12-18', 'officer_id' => $this->dirA->id, 'note' => 'The EC will sign it.'])
            ->assertSessionHasNoErrors();
        $tracker = ReplyTracker::sole();
        $this->assertTrue($tracker->isOwed());
        $this->assertSame($this->ec->id, $tracker->office_id);
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Reply needed by 18 Dec'));
        $this->actingAs($this->paEc)->post(route('correspondence.store', $letter), ['due_on' => '2026-12-18', 'officer_id' => $this->dirA->id])->assertSessionHasErrors('due_on');

        // The officer records progress; only the office chases
        $this->actingAs($this->dirA)->get(route('documents.show', $letter))->assertOk()->assertSee('Reply we owe')->assertSee('Record progress')->assertDontSee('Give it to someone else');
        $this->actingAs($this->dirA)->post(route('correspondence.note', $tracker), ['body' => 'Figures requested from Field Operations.'])->assertSessionHasNoErrors();
        $this->actingAs($this->dirA)->post(route('correspondence.chase', $tracker), ['note' => 'x'])->assertForbidden();
        $this->actingAs($this->paEc)->post(route('correspondence.chase', $tracker), ['note' => 'The EC asks for the draft by Thursday.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Reply chased'));
        $this->assertSame(1, $tracker->fresh()->chases);

        // Given to someone who could not open the letter: they are copied in
        $this->actingAs($this->staffA2)->get(route('documents.show', $letter))->assertForbidden();
        $this->actingAs($this->paEc)->post(route('correspondence.reassign', $tracker), ['officer_id' => $this->staffA2->id, 'note' => 'Draft it for Director A.'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA2)->get(route('documents.show', $letter))->assertOk()->assertSee('Reply we owe');
        $this->actingAs($this->staffA2)->get(route('correspondence.index'))->assertOk()->assertSee('Joint tax audit of telecoms operators');
        $this->actingAs($this->staffB)->get(route('correspondence.index'))->assertOk()->assertDontSee('Joint tax audit of telecoms operators');
        $this->actingAs($this->ec)->get(route('correspondence.index'))->assertOk()->assertSee('Joint tax audit of telecoms operators');
        $this->actingAs($this->paEd)->get(route('correspondence.index'))->assertOk()->assertDontSee('Joint tax audit of telecoms operators');
        $this->actingAs($this->paEc)->post(route('correspondence.due', $tracker), ['due_on' => '2026-12-22', 'reason' => 'Field Operations need a week.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->staffA2, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'New due date'));

        // The reply is dispatched: done, on time
        $reply = $this->replyTo($letter, $this->staffA2);
        $tracker->refresh();
        $this->assertSame(ReplyTracker::ANSWERED, $tracker->status);
        $this->assertSame($reply->id, $tracker->answer_document_id);
        $this->assertTrue($tracker->answeredOnTime());
        $this->assertSame(['opened', 'note', 'chased', 'reassigned', 'due_changed', 'answered'], $tracker->events()->pluck('kind')->all());
        $this->actingAs($this->paEc)->get(route('documents.show', $letter))->assertSee('Replied 7 Dec 2026')->assertSee($reply->reference);
        $this->actingAs($this->dirA)->get(route('documents.show', $reply))->assertSee('Our reply to');

        // Reopened, then closed without a letter
        $this->actingAs($this->paEc)->post(route('correspondence.reopen', $tracker), ['reason' => 'They wrote back asking for the 2025 figures too.', 'due_on' => '2026-12-11'])->assertSessionHasNoErrors();
        $this->assertTrue($tracker->fresh()->isOpen());
        $this->actingAs($this->paEc)->post(route('correspondence.close', $tracker), ['close_reason' => 'answered_otherwise'])->assertSessionHasErrors('close_note');
        $this->actingAs($this->paEc)->post(route('correspondence.close', $tracker), ['close_reason' => 'answered_otherwise', 'close_note' => 'The figures were given at the meeting of 9 Dec.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(ReplyTracker::CLOSED, $tracker->fresh()->status);
        $this->actingAs($this->paEc)->post(route('correspondence.chase', $tracker), ['note' => 'x'])->assertSessionHasErrors('status');
    }

    public function test_the_ed_office_waits_for_a_reply_and_registry_links_it(): void
    {
        Notification::fake();
        $letter = $this->approvedLetter();
        $this->actingAs($this->staffB)->post(route('correspondence.store', $letter), ['due_on' => '2026-12-31', 'officer_id' => $this->staffA->id])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $letter), ['minute' => 'By hand.'])->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', Dispatch::sole()), ['method' => 'hand', 'dispatched_at' => now()->format('Y-m-d H:i')]);
        $letter->refresh();
        $this->assertSame($this->ed->id, $letter->office_id);

        $this->actingAs($this->paEd)->get(route('documents.show', $letter))->assertOk()->assertSee('Do we expect a reply?');
        $this->assertSame('2026-12-28', CorrespondenceService::defaultDue($letter)->toDateString(), '15 working days from dispatch');
        $this->actingAs($this->paEd)->post(route('correspondence.store', $letter), ['due_on' => '2026-12-28', 'officer_id' => $this->staffA->id])->assertSessionHasNoErrors();
        $tracker = ReplyTracker::sole();
        $this->assertFalse($tracker->isOwed());
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Follow up their reply'));

        // A reminder: recorded, and a reminder letter starts from ours
        $this->actingAs($this->paEd)->post(route('correspondence.chase', $tracker), ['note' => 'Phoned their accountant; promised next week.'])->assertSessionHasNoErrors();
        $this->assertSame(1, $tracker->fresh()->chases);
        $this->actingAs($this->paEd)->get(route('documents.create', ['related' => $letter->reference, 'type' => 'outgoing']))->assertOk()
            ->assertSee('Reminder: Demand for outstanding PAYE remittances')->assertSee('Sunrise Bottling Ltd');
        $this->actingAs($this->paEd)->get(route('correspondence.index', ['direction' => 'awaited']))->assertOk()->assertSee('Demand for outstanding PAYE remittances');

        // Registry logs a letter quoting an unknown reference: kept, not linked
        $other = $this->logLetter(['external_party' => 'Sunrise Bottling Ltd', 'subject' => 'Change of address', 'in_reply_to' => 'ABC/123', 'to_user_id' => $this->dirA->id]);
        $this->assertNull($other->related_document_id);
        $this->assertSame('ABC/123', $other->meta['our_reference']);
        $this->assertTrue($tracker->fresh()->isOpen());

        // Their reply, quoting our reference: linked, and the office is told
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00'));
        $theirs = $this->logLetter(['external_party' => 'Sunrise Bottling Ltd', 'subject' => 'Re: outstanding PAYE remittances', 'in_reply_to' => $letter->reference,
            'to_user_id' => $this->dirA->id, 'received_at' => now()->subHour()->format('Y-m-d H:i')]);
        $this->assertSame($letter->id, $theirs->related_document_id);
        $tracker->refresh();
        $this->assertSame(ReplyTracker::ANSWERED, $tracker->status);
        $this->assertSame($theirs->id, $tracker->answer_document_id);
        $this->assertTrue($tracker->answeredOnTime());
        Notification::assertSentTo([$this->staffA, $this->paEd], OfficeNotice::class, fn ($n) => str_starts_with($n->headline, 'Reply received'));
        $this->assertTrue($this->staffA->can('view', $theirs->fresh()), 'the officer following up can open the reply the notice links to');
        $this->actingAs($this->dirA)->get(route('documents.show', $theirs))->assertSee('Their reply to our letter');
    }

    public function test_reminders_reports_and_linking_by_hand(): void
    {
        Notification::fake();
        $service = app(CorrespondenceService::class);
        $letter = $this->logLetter();
        $owed = $service->track($letter->fresh(), ['due_on' => '2026-12-08', 'officer_id' => $this->dirA->id], $this->paEc);
        $ours = $this->approvedLetter();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $ours), []);
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', Dispatch::sole()), ['method' => 'post', 'dispatched_at' => now()->format('Y-m-d H:i')]);
        $awaited = $service->track($ours->fresh(), ['due_on' => '2026-12-08', 'officer_id' => $this->staffA->id], $this->paEd);

        // Due tomorrow: the officer is reminded
        $this->artisan('correspondence:reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => $n->headline === 'Correspondence: reminder' && str_contains($n->detail, 'Replies you owe, due soon'));
        Notification::assertNotSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->headline === 'Correspondence: reminder');

        // The day after it fell due: the officer and the office's P.A.; for ours, a reminder to send
        Carbon::setTestNow(Carbon::parse('2026-12-09 08:00'));
        Notification::fake();
        $this->artisan('correspondence:reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Replies you owe, overdue'));
        Notification::assertSentTo($this->paEc, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Replies overdue in your office (chase them)'));
        Notification::assertSentTo([$this->staffA, $this->paEd], OfficeNotice::class, fn ($n) => str_contains($n->detail, 'No reply yet (send a reminder)'));

        // Not every day after that, but on Mondays, with a count for the EC and the ED
        Carbon::setTestNow(Carbon::parse('2026-12-10 08:00'));
        Notification::fake();
        $this->artisan('correspondence:reminders')->assertSuccessful();
        Notification::assertNothingSent();
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00'));
        $this->artisan('correspondence:reminders')->assertSuccessful();
        Notification::assertSentTo($this->ec, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Overdue in the Office of the Executive Chairman: 1 reply we owe'));
        Notification::assertSentTo($this->ed, OfficeNotice::class, fn ($n) => str_contains($n->detail, '1 reply we await'));

        // Dashboard, sidebar and reports
        $this->actingAs($this->dirA)->get(route('dashboard'))->assertOk()->assertSee('Replies you owe')->assertSee('1 overdue');
        $this->actingAs($this->paEc)->get(route('dashboard'))->assertOk()->assertSee('Replies we owe');
        $this->actingAs($this->paEc)->get(route('correspondence.index', ['status' => 'overdue']))->assertOk()->assertSee('Overdue since 8 Dec');
        $this->actingAs($this->paEc)->get(route('correspondence.reports'))->assertOk()->assertSee('Office of the Executive Chairman');
        $this->actingAs($this->paEc)->get(route('correspondence.reports', ['report' => 'officers']))->assertOk()->assertSee('Director A');
        $this->actingAs($this->ec)->get(route('correspondence.reports', ['report' => 'open']))->assertOk()->assertSee('We await')->assertSee('We owe');
        $this->actingAs($this->paEd)->get(route('correspondence.reports', ['report' => 'open', 'export' => 'csv']))->assertOk()->assertDownload();
        $this->actingAs($this->dirA)->get(route('correspondence.reports'))->assertForbidden();

        // Linked by hand: our reply has to be one of ours, their reply one Registry logged
        $this->actingAs($this->paEc)->post(route('correspondence.attach', $owed), ['reference' => $letter->reference])->assertSessionHasErrors('reference');
        $this->actingAs($this->paEc)->post(route('correspondence.attach', $owed), ['reference' => 'NOPE/1'])->assertSessionHasErrors('reference');
        $this->actingAs($this->paEd)->post(route('correspondence.attach', $owed), ['reference' => $ours->reference])->assertForbidden();
        $theirs = $this->logLetter(['subject' => 'Their answer, logged without our reference', 'to_user_id' => $this->dirA->id]);
        $this->actingAs($this->paEd)->post(route('correspondence.attach', $awaited), ['reference' => $ours->reference])->assertSessionHasErrors('reference');
        $this->actingAs($this->paEd)->post(route('correspondence.attach', $awaited), ['reference' => $theirs->reference])->assertSessionHasNoErrors();
        $this->assertSame(ReplyTracker::ANSWERED, $awaited->fresh()->status);
        $this->assertFalse($awaited->fresh()->answeredOnTime());
        $this->assertSame($ours->id, $theirs->fresh()->related_document_id);
    }
}
