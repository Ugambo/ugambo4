<?php

namespace Tests\Feature\Registry;

use App\Mail\LetterDispatched;
use App\Models\Dispatch;
use App\Models\DispatchEmail;
use App\Support\Attachments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class DispatchEmailTest extends RegistryTestCase
{
    private function dispatchFor(array $meta = []): Dispatch
    {
        $doc = $this->approvedLetter($meta);
        Attachments::store(UploadedFile::fake()->create('schedule-of-arrears.pdf', 40, 'application/pdf'), $doc, $this->staffA);
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc))->assertSessionHasNoErrors();

        return Dispatch::sole();
    }

    public function test_the_writer_can_name_copies_and_registry_sends_them_with_the_enclosures(): void
    {
        Mail::fake();
        $dispatch = $this->dispatchFor(['recipient_cc' => 'finance@sunrise.example; Legal@Sunrise.example']);
        $this->assertSame(['finance@sunrise.example', 'legal@sunrise.example'], $dispatch->cc_emails);

        $this->actingAs($this->registry)->get(route('dispatch.show', $dispatch))->assertOk()->assertSee('Attach the enclosures too')->assertSee('schedule-of-arrears.pdf');
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), [
            'method' => 'email', 'dispatched_at' => now()->format('Y-m-d H:i'), 'email_now' => '1',
            'cc_emails' => 'finance@sunrise.example, legal@sunrise.example', 'with_enclosures' => '1',
        ])->assertSessionHasNoErrors();

        Mail::assertSent(LetterDispatched::class, fn ($m) => $m->hasTo('md@sunrise.example') && $m->hasCc('finance@sunrise.example') && $m->hasCc('legal@sunrise.example')
            && count($m->files) === 2 && $m->files[1]->original_name === 'schedule-of-arrears.pdf');
        $log = DispatchEmail::sole();
        $this->assertSame('sent', $log->status);
        $this->assertSame(['finance@sunrise.example', 'legal@sunrise.example'], $log->cc);
        $this->assertCount(2, $log->files['attached']);
        $this->assertStringContainsString('copy to finance@sunrise.example', $dispatch->document->movements()->reorder('id', 'desc')->first()->minute);
        $this->actingAs($this->registry)->get(route('dispatch.show', $dispatch))->assertSee('Emails sent from the e-Office')->assertSee('Email the letter again');
    }

    public function test_bad_copy_addresses_are_refused(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'type' => 'outgoing', 'meta' => ['recipient_organisation' => 'Sunrise', 'recipient_email' => 'md@sunrise.example', 'recipient_cc' => 'ok@sunrise.example, not-an-address'],
        ]))->assertSessionHasErrors('meta.recipient_cc');

        $dispatch = $this->dispatchFor();
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), [
            'method' => 'email', 'dispatched_at' => now()->format('Y-m-d H:i'), 'email_now' => '1', 'cc_emails' => 'nope',
        ])->assertSessionHasErrors('cc_emails');
    }

    public function test_enclosures_over_the_size_limit_are_left_out_and_named(): void
    {
        Mail::fake();
        config(['eoffice.email_attachment_limit_mb' => 1]);
        $dispatch = $this->dispatchFor();
        Attachments::store(UploadedFile::fake()->create('big-scan.pdf', 2048, 'application/pdf'), $dispatch->document, $this->staffA);

        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), [
            'method' => 'email', 'dispatched_at' => now()->format('Y-m-d H:i'), 'email_now' => '1', 'with_enclosures' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['big-scan.pdf'], DispatchEmail::sole()->files['left_out']);
        Mail::assertSent(LetterDispatched::class, fn ($m) => $m->leftOut === ['big-scan.pdf'] && count($m->files) === 2);
    }

    public function test_a_dispatched_letter_can_be_emailed_again_and_failures_are_logged(): void
    {
        Mail::fake();
        $dispatch = $this->dispatchFor();
        $this->actingAs($this->registry)->post(route('dispatch.dispatched', $dispatch), ['method' => 'hand', 'dispatched_at' => now()->format('Y-m-d H:i')]);

        $this->actingAs($this->staffB)->post(route('dispatch.resend', $dispatch), ['to_email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($this->registry)->post(route('dispatch.resend', $dispatch), ['to_email' => 'accounts@sunrise.example'])->assertSessionHasNoErrors();
        Mail::assertSent(LetterDispatched::class, fn ($m) => $m->hasTo('accounts@sunrise.example') && count($m->files) === 1);
        $this->assertSame('resend', DispatchEmail::sole()->kind);

        // A mail server error marks the email as not sent, with the reason
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection refused by mail server'));
        try {
            $this->actingAs($this->registry)->post(route('dispatch.resend', $dispatch), ['to_email' => 'accounts@sunrise.example']);
        } catch (RuntimeException) {
        }
        $failed = DispatchEmail::latest('id')->first();
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('Connection refused', $failed->error);
    }
}
