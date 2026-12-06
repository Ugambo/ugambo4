<?php

namespace Tests\Feature\Documents;

use App\Models\Delegation;
use App\Models\Document;
use App\Models\DocumentPdf;
use App\Models\Setting;
use App\Support\SigningGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

class SigningTest extends DocumentTestCase
{
    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function approve($user, $doc, array $extra = [])
    {
        return $this->actingAs($user)->post(route('documents.act', $doc), ['action' => 'approve'] + $extra);
    }

    public function test_approval_needs_pin_or_password(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);

        $this->approve($this->dirA, $doc)->assertSessionHasErrors('signing_secret');
        $this->approve($this->dirA, $doc, ['signing_secret' => 'nope'])->assertSessionHasErrors('signing_secret');
        $this->assertSame(0, $doc->signatures()->count());

        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123'])->assertSessionHasNoErrors();
        $sig = $doc->signatures()->sole();
        $this->assertSame('password', $sig->verified_by);
        $this->assertSame('Director A', $sig->signer_name);

        $this->assertDatabaseHas('activity_log', ['causer_id' => $this->dirA->id, 'description' => 'Wrong PIN/password when signing']);
    }

    public function test_pin_works_for_signing(): void
    {
        $this->dirA->forceFill(['signing_pin' => Hash::make('482913')])->save();
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->approve($this->dirA, $doc, ['signing_secret' => '482913'])->assertSessionHasNoErrors();
        $this->assertSame('pin', $doc->signatures()->sole()->verified_by);
    }

    public function test_five_wrong_tries_block_signing(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        foreach (range(1, SigningGuard::MAX_ATTEMPTS) as $i) {
            $this->approve($this->dirA, $doc, ['signing_secret' => 'wrong'.$i]);
        }
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123'])
            ->assertSessionHasErrors(['signing_secret' => 'Too many wrong attempts. Signing is blocked for 15 more minute(s).']);
        $this->assertSame(0, $doc->signatures()->count());
        RateLimiter::clear('signing:'.$this->dirA->id);
    }

    public function test_approval_without_a_signature_on_file_is_refused(): void
    {
        $doc = $this->sent($this->staffA2, $this->hodA);
        $this->flow()->forward($doc, $this->hodA, $this->hodA, $this->dirA, null);
        $this->dirA->forceFill(['signature_path' => null])->save();

        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertSee('You need a signature before you can approve');
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123'])->assertSessionHasErrors('signing_secret');
    }

    public function test_each_signature_creates_a_stored_pdf_version_with_hash_and_code(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['addressed_to_id' => $this->ec->id]);
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123', 'to_user_id' => $this->ed->id]);
        $this->approve($this->ed, $doc->fresh(), ['signing_secret' => 'Password123', 'to_user_id' => $this->ec->id]);
        $this->approve($this->ec, $doc->fresh(), ['signing_secret' => 'Password123']);

        $pdfs = $doc->pdfs()->get();
        $this->assertSame([1, 2, 3], $pdfs->pluck('version')->all());
        foreach ($pdfs as $pdf) {
            $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $pdf->verification_code);
            Storage::disk('local')->assertExists($pdf->path);
            $bytes = Storage::disk('local')->get($pdf->path);
            $this->assertStringStartsWith('%PDF', $bytes);
            $this->assertSame(hash('sha256', $bytes), $pdf->sha256);
        }

        $final = $doc->signatures()->get()->last();
        $this->assertTrue($final->is_final);
        $this->assertTrue($final->with_stamp, 'EC final approval carries the office stamp');
        $this->assertFalse($doc->signatures()->first()->with_stamp);
        $this->assertNotNull($doc->fresh()->locked_at);
    }

    public function test_signature_image_is_snapshotted(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123']);
        $sig = $doc->signatures()->sole();

        $this->assertNotSame($this->dirA->fresh()->signature_path, $sig->image_path);
        $this->giveSignature($this->dirA); // replace the profile signature
        Storage::disk('local')->assertExists($sig->image_path);
    }

    public function test_author_can_sign_when_sending_and_then_cannot_recall(): void
    {
        $this->giveSignature($this->staffA);
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['sign' => '1', 'signing_secret' => 'bad']))
            ->assertSessionHasErrors('signing_secret');
        $this->assertSame(0, Document::count(), 'nothing is saved when the PIN is wrong');

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['sign' => '1', 'signing_secret' => 'Password123']))
            ->assertSessionHasNoErrors();
        $doc = Document::sole();
        $this->assertSame('author', $doc->signatures()->sole()->kind);
        $this->assertTrue($doc->isLocked());
        $this->assertSame(1, $doc->pdfs()->count());

        $this->actingAs($this->staffA)->post(route('documents.recall', $doc))->assertForbidden();
    }

    public function test_delegate_writing_for_principal_cannot_sign_for_them(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true]);
        $this->giveSignature($this->staffA2);

        $this->actingAs($this->staffA2)->post(route('documents.store'), $this->composePayload([
            'author_id' => $this->dirA->id, 'addressed_to_id' => $this->ed->id, 'sign' => '1', 'signing_secret' => 'Password123',
        ]))->assertSessionHasErrors('sign');
    }

    public function test_pdf_download_needs_view_permission(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);

        // Unsigned: a working copy rendered on the fly
        $this->actingAs($this->staffA)->get(route('documents.pdf', $doc))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(0, DocumentPdf::count());

        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123']);
        $pdf = $doc->pdfs()->sole();
        $response = $this->actingAs($this->staffA)->get(route('documents.pdf', [$doc, 'download' => 1]));
        $response->assertOk();
        $this->assertSame($pdf->sha256, hash('sha256', $response->getContent()));
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));

        $this->actingAs($this->staffB)->get(route('documents.pdf', $doc))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('documents.pdf', [$doc, 'version' => 9]))->assertNotFound();
    }

    public function test_document_page_shows_signatures_and_code(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123']);
        $code = $doc->pdfs()->sole()->verification_code;

        $this->actingAs($this->staffA)->get(route('documents.show', $doc))
            ->assertOk()->assertSee('Signed PDF (v1)')->assertSee($code)->assertSee('🔒 Signed', false);
    }

    public function test_verification_page_public_mode(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['subject' => 'Secret subject line']);
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123']);
        $pdf = $doc->pdfs()->sole();

        // Guest: limited details, no subject
        $this->asGuest()->get(route('verify.show', $pdf->verification_code))
            ->assertOk()->assertSee('Genuine memo')->assertSee($doc->reference)->assertSee('Director A')
            ->assertDontSee('Secret subject line')->assertDontSee('Open in e-Office');

        // Lower case and without dashes still works
        $this->get('/verify/'.strtolower(str_replace('-', '', $pdf->verification_code)))->assertOk()->assertSee('Genuine memo');

        // Staff who can read it get the subject and a link
        $this->actingAs($this->staffA)->get(route('verify.show', $pdf->verification_code))
            ->assertSee('Secret subject line')->assertSee('Open in e-Office');
    }

    public function test_unknown_code_is_not_recognised(): void
    {
        $this->get(route('verify.show', 'AAAA-BBBB-CCCC'))->assertOk()->assertSee('Not recognised');
    }

    public function test_superseded_version_is_flagged(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['addressed_to_id' => $this->ed->id]);
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123', 'to_user_id' => $this->ed->id]);
        $this->approve($this->ed, $doc->fresh(), ['signing_secret' => 'Password123']);
        [$v1, $v2] = $doc->pdfs()->get()->all();

        $this->asGuest()->get(route('verify.show', $v1->verification_code))->assertSee('A later signed version (v2) exists')->assertDontSee('The ED');
        $this->get(route('verify.show', $v2->verification_code))->assertDontSee('later signed version')->assertSee('The ED');
    }

    public function test_confidential_signatories_hidden_from_public(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['is_confidential' => true]);
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123']);
        $code = $doc->pdfs()->sole()->verification_code;

        $this->asGuest()->get(route('verify.show', $code))->assertSee('Genuine memo')->assertDontSee('Director A');
        $this->actingAs($this->dirA)->get(route('verify.show', $code))->assertSee('Director A');
    }

    public function test_login_mode_requires_sign_in(): void
    {
        Setting::put('verify_mode', 'login');
        $this->get(route('verify.show', 'AAAA-BBBB-CCCC'))->assertRedirect(route('login'));
        $this->actingAs($this->staffA)->get(route('verify.show', 'AAAA-BBBB-CCCC'))->assertOk();
    }

    public function test_file_check_detects_alteration(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->approve($this->dirA, $doc, ['signing_secret' => 'Password123']);
        $pdf = $doc->pdfs()->sole();
        $bytes = Storage::disk('local')->get($pdf->path);

        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, $bytes);
        $this->asGuest()->post(route('verify.check', $pdf->verification_code), ['file' => new UploadedFile($tmp, 'memo.pdf', 'application/pdf', null, true)])
            ->assertOk()->assertSee('has not been altered');

        file_put_contents($tmp, $bytes."\n% tampered");
        $this->post(route('verify.check', $pdf->verification_code), ['file' => new UploadedFile($tmp, 'memo.pdf', 'application/pdf', null, true)])
            ->assertOk()->assertSee('does not match');
    }
}
