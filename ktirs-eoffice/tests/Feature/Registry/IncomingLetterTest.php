<?php

namespace Tests\Feature\Registry;

use App\Enums\DocumentStatus;
use App\Enums\MovementAction;
use App\Enums\Rank;
use App\Models\Document;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class IncomingLetterTest extends RegistryTestCase
{
    public function test_registry_logs_a_letter_and_it_reaches_the_first_recipient(): void
    {
        $doc = $this->logLetter();

        $this->assertMatchesRegularExpression('#/REG/IN/\d{4}/0001$#', $doc->reference);
        $this->assertSame(DocumentStatus::InProgress, $doc->status);
        $this->assertSame($this->ec->id, $doc->current_holder_id);
        $this->assertSame($this->registry->id, $doc->created_by);
        $this->assertNull($doc->directorate_id, 'A letter to the EC belongs to the Office of the EC');
        $this->assertSame('Federal Inland Revenue Service', $doc->external_party);
        $this->assertSame('FIRS/KT/22/104', $doc->external_reference);
        $this->assertSame(MovementAction::Received, $doc->movements()->first()->action);
        $this->assertSame(1, $doc->attachments()->where('category', 'scan')->count());
        $this->assertStringContainsString('Requests a joint audit team.', $doc->body);
        $this->assertSame(1, $this->ec->notifications()->count());

        $this->actingAs($this->ec)->get(route('documents.show', $doc))->assertOk()
            ->assertSee('Federal Inland Revenue Service')->assertSee('Scanned letter')->assertSee('Reply by letter');
    }

    public function test_photographed_pages_are_combined_into_one_pdf(): void
    {
        $doc = $this->logLetter(['scans' => [
            UploadedFile::fake()->image('page1.jpg', 900, 1200),
            UploadedFile::fake()->image('page2.png', 900, 1200),
        ]]);

        $scans = $doc->attachments()->where('category', 'scan')->get();
        $this->assertCount(1, $scans);
        $this->assertSame('application/pdf', $scans[0]->mime);
        $this->assertStringContainsString('2 pages', $scans[0]->original_name);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($scans[0]->path));
    }

    public function test_photos_can_be_kept_as_separate_images(): void
    {
        $doc = $this->logLetter(['combine_photos' => '0', 'scans' => [
            UploadedFile::fake()->image('page1.jpg'), UploadedFile::fake()->image('page2.jpg'),
        ]]);

        $this->assertSame(2, $doc->attachments()->where('mime', 'like', 'image/%')->count());
    }

    public function test_a_scan_is_required_and_must_be_pdf_or_image(): void
    {
        $this->actingAs($this->registry)->post(route('incoming.store'), $this->letterPayload(['scans' => []]))->assertSessionHasErrors('scans');
        $this->actingAs($this->registry)->post(route('incoming.store'), $this->letterPayload(['scans' => [UploadedFile::fake()->create('x.docx', 10)]]))
            ->assertSessionHasErrors('scans.0');
        $this->actingAs($this->registry)->post(route('incoming.store'), $this->letterPayload(['received_at' => now()->addDay()->format('Y-m-d H:i')]))
            ->assertSessionHasErrors('received_at');
        $this->assertSame(0, Document::count());
    }

    public function test_only_registry_logs_letters_and_the_register_is_limited(): void
    {
        $this->actingAs($this->staffA)->get(route('incoming.create'))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('incoming.store'), $this->letterPayload())->assertForbidden();
        $this->actingAs($this->staffA)->get(route('incoming.index'))->assertForbidden();

        $doc = $this->logLetter();
        $this->actingAs($this->registry)->get(route('incoming.index'))->assertOk()->assertSee($doc->reference);
        $this->actingAs($this->ec)->get(route('incoming.index'))->assertOk()->assertSee($doc->reference)->assertDontSee('Log a letter');

        $auditor = $this->userOfRank(Rank::Staff)->assignRole(Roles::AUDITOR);
        $this->actingAs($auditor)->get(route('incoming.index'))->assertOk();
    }

    public function test_a_letter_to_a_director_moves_through_the_normal_workflow(): void
    {
        $doc = $this->logLetter(['to_user_id' => $this->dirA->id]);
        $this->assertSame($this->a->id, $doc->directorate_id);

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'forward', 'to_user_id' => $this->staffA->id, 'minute' => 'Please treat.'])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->staffA->id, $doc->fresh()->current_holder_id);
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertOk();
        $this->actingAs($this->staffB)->get(route('documents.show', $doc))->assertForbidden();
    }

    public function test_other_registry_officers_see_open_letters_but_not_confidential_ones(): void
    {
        $open = $this->logLetter();
        $secret = $this->logLetter(['is_confidential' => '1', 'subject' => 'Petition against an officer']);

        $this->actingAs($this->registry2)->get(route('documents.show', $open))->assertOk();
        $this->actingAs($this->registry2)->get(route('documents.show', $secret))->assertForbidden();
        // The register still lists it for Registry, who logged it
        $this->actingAs($this->registry2)->get(route('incoming.index'))->assertSee($secret->reference)->assertSee('Petition against an officer');

        $auditor = $this->userOfRank(Rank::Staff)->assignRole(Roles::AUDITOR);
        $this->actingAs($auditor)->get(route('incoming.index'))->assertSee($secret->reference)->assertDontSee('Petition against an officer');
    }

    public function test_acknowledgment_slip(): void
    {
        $doc = $this->logLetter();

        $response = $this->actingAs($this->registry)->get(route('incoming.slip', $doc))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->actingAs($this->ec)->get(route('incoming.slip', $doc))->assertOk();
        $this->actingAs($this->staffB)->get(route('incoming.slip', $doc))->assertForbidden();

        $memo = $this->sent($this->staffA, $this->dirA);
        $this->actingAs($this->registry)->get(route('incoming.slip', $memo))->assertNotFound();
    }

    public function test_incoming_letters_cannot_be_composed_or_recalled(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['type' => 'incoming']))->assertSessionHasErrors('type');

        $doc = $this->logLetter();
        $this->assertFalse($this->registry->can('recall', $doc->fresh()));
    }

    public function test_registry_numbers_run_in_one_series_and_the_register_exports_safely(): void
    {
        $first = $this->logLetter(['to_user_id' => $this->dirA->id]);
        $second = $this->logLetter(['to_user_id' => $this->dirB->id, 'external_party' => '=HYPERLINK("http://x")']);
        $this->assertStringEndsWith('0001', $first->reference);
        $this->assertStringEndsWith('0002', $second->reference);

        $csv = $this->actingAs($this->registry)->get(route('incoming.index', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString($first->reference, $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_register_filters(): void
    {
        $this->logLetter(['to_user_id' => $this->dirA->id, 'received_via' => 'post', 'subject' => 'Posted letter']);
        $this->logLetter(['subject' => 'Hand delivered letter']);

        $this->actingAs($this->registry)->get(route('incoming.index', ['via' => 'post']))->assertSee('Posted letter')->assertDontSee('Hand delivered letter');
        $this->actingAs($this->registry)->get(route('incoming.index', ['directorate' => $this->a->id]))->assertSee('Posted letter')->assertDontSee('Hand delivered letter');
        $this->actingAs($this->registry)->get(route('incoming.index', ['q' => 'Hand']))->assertSee('Hand delivered letter')->assertDontSee('Posted letter');
    }

    public function test_reply_by_letter_prefills_the_addressee(): void
    {
        $doc = $this->logLetter();

        $this->actingAs($this->ec)->get(route('documents.create', ['type' => 'outgoing', 'related' => $doc->reference]))
            ->assertOk()->assertSee('Federal Inland Revenue Service')->assertSee('FIRS/KT/22/104');
    }
}
