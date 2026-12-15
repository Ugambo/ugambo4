<?php

namespace Tests\Feature\Registry;

use App\Enums\DispatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Mail\LetterDispatched;
use App\Models\Dispatch;
use App\Models\Document;
use App\Notifications\OfficeNotice;
use App\Services\Registry\RegistryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

class DispatchTest extends RegistryTestCase
{
    public function test_an_outgoing_letter_needs_an_outside_addressee(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['type' => 'outgoing']))
            ->assertSessionHasErrors(['meta.recipient_organisation', 'meta.recipient_address']);

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'type' => 'outgoing',
            'meta' => ['recipient_organisation' => 'Sunrise Bottling Ltd', 'recipient_email' => 'md@sunrise.example'],
        ]))->assertSessionHasNoErrors();

        $doc = Document::latest('id')->first();
        $this->assertMatchesRegularExpression('#/DIRA/OUT/#', $doc->reference);
        $this->assertSame('Sunrise Bottling Ltd', $doc->external_party);
    }

    public function test_approved_letter_is_sent_to_registry_for_dispatch(): void
    {
        Notification::fake();
        $doc = $this->approvedLetter();

        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertSee('Send for dispatch');
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc), ['minute' => 'Deliver by hand.'])->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertNull($doc->current_holder_id);
        $this->assertSame(DocumentStatus::Approved, $doc->status);
        $this->assertNotNull($doc->closed_at);
        $this->assertSame(MovementAction::SentForDispatch, $doc->movements()->reorder('id', 'desc')->first()->action);

        $dispatch = Dispatch::sole();
        $this->assertSame(DispatchStatus::Pending, $dispatch->status);
        $this->assertSame($doc->reference, $dispatch->reference);
        $this->assertSame('The Managing Director', $dispatch->addressee_name);
        $this->assertSame('md@sunrise.example', $dispatch->addressee_email);
        $this->assertSame($this->dirA->id, $dispatch->requested_by);
        $this->assertMatchesRegularExpression('#/REG/DSP/\d{4}/0001$#', $dispatch->dispatch_number);
        $signed = $dispatch->attachments()->where('category', 'signed_copy')->sole();
        $this->assertSame($doc->latestPdf->sha256, $signed->sha256, 'Registry gets the exact signed file');

        Notification::assertSentTo([$this->registry, $this->registry2], OfficeNotice::class);
        Notification::assertNotSentTo($this->staffB, OfficeNotice::class);
    }

    public function test_letters_go_for_dispatch_only_when_approved_and_only_by_the_holder(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['type' => DocumentType::Outgoing, 'meta' => ['recipient_organisation' => 'X Ltd', 'recipient_address' => 'Katsina']]);

        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc))->assertSessionHasErrors('action');
        $this->actingAs($this->staffB)->post(route('documents.send-for-dispatch', $doc))->assertForbidden();

        $memo = $this->sent($this->staffA, $this->dirA);
        $this->flow()->approve($memo, $this->dirA, $this->dirA, null, null, 'password');
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $memo->fresh()))->assertSessionHasErrors('action');
        $this->assertSame(0, Dispatch::count());
    }

    public function test_registry_records_a_hand_dispatch_and_then_delivery_with_proof(): void
    {
        $doc = $this->approvedLetter();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc));
        $dispatch = Dispatch::sole();

        $this->actingAs($this->staffA)->post(route('dispatch.dispatched', $dispatch), ['method' => 'hand', 'dispatched_at' => now()->format('Y-m-d H:i')])->assertForbidden();
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), ['method' => 'courier', 'dispatched_at' => now()->format('Y-m-d H:i')])
            ->assertSessionHasErrors('courier_name');

        // A ticked "send by email" box left over from the email option is ignored for hand delivery
        Mail::fake();
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), ['method' => 'hand', 'dispatched_at' => now()->format('Y-m-d H:i'), 'email_now' => '1'])
            ->assertSessionHasNoErrors();
        Mail::assertNothingQueued();
        $dispatch->refresh();
        $this->assertSame(DispatchStatus::Dispatched, $dispatch->status);
        $this->assertFalse($dispatch->emailed_by_system);
        $this->assertSame($this->registry->id, $dispatch->dispatched_by);

        $last = $doc->movements()->reorder('id', 'desc')->first();
        $this->assertSame(MovementAction::Dispatched, $last->action);
        $this->assertStringContainsString($dispatch->dispatch_number, $last->minute);
        $this->assertTrue($this->staffA->notifications()->get()->contains(fn ($n) => str_contains($n->data['headline'] ?? '', 'dispatched')));

        // Delivery needs proof when nothing is on file yet
        $this->actingAs($this->registry)->post(route('dispatch.confirm', $dispatch), ['outcome' => 'delivered', 'delivered_at' => today()->toDateString()])
            ->assertSessionHasErrors('proofs');
        $this->actingAs($this->registry)->post(route('dispatch.confirm', $dispatch), [
            'outcome' => 'delivered', 'delivered_at' => today()->toDateString(), 'received_by_name' => 'Receptionist',
            'proofs' => [UploadedFile::fake()->image('acknowledged.jpg')],
        ])->assertSessionHasNoErrors();
        $this->assertSame(DispatchStatus::Delivered, $dispatch->fresh()->status);
        $this->assertSame(1, $dispatch->attachments()->where('category', 'proof')->count());
    }

    public function test_registry_can_email_the_signed_letter_from_the_e_office(): void
    {
        Mail::fake();
        $doc = $this->approvedLetter();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc));
        $dispatch = Dispatch::sole();

        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), [
            'method' => 'email', 'dispatched_at' => now()->format('Y-m-d H:i'), 'email_now' => '1', 'addressee_email' => 'accounts@sunrise.example',
        ])->assertSessionHasNoErrors();

        Mail::assertSent(LetterDispatched::class, fn ($mail) => $mail->hasTo('accounts@sunrise.example') && $mail->dispatch->is($dispatch));
        $this->assertSame('sent', $dispatch->emails()->sole()->status);
        $dispatch->refresh();
        $this->assertTrue($dispatch->emailed_by_system);
        $this->assertSame('accounts@sunrise.example', $dispatch->addressee_email);

        // The e-Office email is the proof: delivery can be confirmed without an upload
        $this->actingAs($this->registry)->post(route('dispatch.confirm', $dispatch), ['outcome' => 'delivered', 'delivered_at' => today()->toDateString()])
            ->assertSessionHasNoErrors();
    }

    public function test_returned_letters_need_a_reason_and_the_requester_is_told(): void
    {
        $doc = $this->approvedLetter();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc));
        $dispatch = Dispatch::sole();
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), ['method' => 'post', 'dispatched_at' => now()->format('Y-m-d H:i')]);

        $this->actingAs($this->registry)->post(route('dispatch.confirm', $dispatch), ['outcome' => 'returned', 'delivered_at' => today()->toDateString()])
            ->assertSessionHasErrors('notes');
        Notification::fake();
        $this->actingAs($this->registry)->post(route('dispatch.confirm', $dispatch), ['outcome' => 'returned', 'delivered_at' => today()->toDateString(), 'notes' => 'Addressee moved.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(DispatchStatus::Returned, $dispatch->fresh()->status);
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'returned'));
    }

    public function test_letters_produced_elsewhere_can_be_entered(): void
    {
        $payload = [
            'reference' => 'KTIRS/ADM/114', 'letter_date' => today()->toDateString(), 'subject' => 'Invitation to stakeholders forum',
            'addressee_organisation' => 'Katsina Chamber of Commerce', 'addressee_address' => 'Katsina',
            'signed_copy' => [UploadedFile::fake()->create('signed.pdf', 50, 'application/pdf')],
        ];
        $this->actingAs($this->staffA)->post(route('dispatch.store'), $payload)->assertForbidden();
        $this->actingAs($this->registry)->post(route('dispatch.store'), array_merge($payload, ['signed_copy' => []]))->assertSessionHasErrors('signed_copy');
        $this->actingAs($this->registry)->post(route('dispatch.store'), $payload)->assertSessionHasNoErrors();

        $dispatch = Dispatch::sole();
        $this->assertNull($dispatch->document_id);
        $this->assertSame(DispatchStatus::Pending, $dispatch->status);
        $this->assertSame(1, $dispatch->attachments()->where('category', 'signed_copy')->count());
    }

    public function test_register_and_record_access(): void
    {
        $doc = $this->approvedLetter();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc));
        $dispatch = Dispatch::sole();
        $file = $dispatch->attachments()->first();

        $this->actingAs($this->staffB)->get(route('dispatch.index'))->assertForbidden();
        $this->actingAs($this->registry)->get(route('dispatch.index'))->assertOk()->assertSee($dispatch->dispatch_number);
        $this->actingAs($this->ec)->get(route('dispatch.index'))->assertOk()->assertDontSee('Enter a letter produced elsewhere');

        // The requester and the letter's author follow it; others do not
        $this->actingAs($this->dirA)->get(route('dispatch.show', $dispatch))->assertOk()->assertDontSee('Record the dispatch');
        $this->actingAs($this->staffA)->get(route('dispatch.show', $dispatch))->assertOk();
        $this->actingAs($this->staffA)->get(route('dispatch.files.show', [$dispatch, $file]))->assertOk();
        $this->actingAs($this->staffB)->get(route('dispatch.show', $dispatch))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('dispatch.files.show', [$dispatch, $file]))->assertForbidden();
        $this->actingAs($this->registry)->get(route('dispatch.show', $dispatch))->assertOk()->assertSee('Record the dispatch');

        // A file of another record cannot be fetched through this one
        $other = app(RegistryService::class)->recordExternal(['reference' => 'X/1', 'subject' => 'Other', 'addressee_name' => 'Someone'],
            [UploadedFile::fake()->create('other.pdf', 10, 'application/pdf')], $this->registry);
        $this->actingAs($this->registry)->get(route('dispatch.files.show', [$dispatch, $other->attachments()->first()]))->assertNotFound();

        $csv = $this->actingAs($this->registry)->get(route('dispatch.index', ['export' => 'csv']))->streamedContent();
        $this->assertStringContainsString($dispatch->dispatch_number, $csv);
    }

    public function test_the_letter_page_shows_dispatch_progress(): void
    {
        $doc = $this->approvedLetter();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc));

        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertOk()
            ->assertSee('Awaiting dispatch')->assertSee(Dispatch::sole()->dispatch_number)->assertSee('Sunrise Bottling Ltd');
        $this->actingAs($this->staffA)->get(route('documents.pdf', $doc))->assertOk();
    }
}
