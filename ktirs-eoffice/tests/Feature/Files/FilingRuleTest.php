<?php

namespace Tests\Feature\Files;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\FileItem;
use App\Models\StaffRecord;
use App\Services\DocumentPdfService;
use Illuminate\Http\UploadedFile;

/** Every document ends up in a file: chosen when written, or before it is closed. */
class FilingRuleTest extends FileTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['eoffice.require_file' => '1']);
    }

    public function test_a_memo_is_not_sent_without_its_file_and_is_filed_when_sent(): void
    {
        $file = $this->openFile(['custodian_id' => $this->dirA->id]);

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload())
            ->assertSessionHasErrors(['file_id' => 'Choose the file this goes into. Every memo is kept in a file.']);
        $this->assertSame(0, Document::count());

        // A draft keeps the chosen file but is not filed yet
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['intent' => 'draft', 'file_id' => $file->id]))->assertSessionHasNoErrors();
        $draft = Document::sole();
        $this->assertSame($file->id, $draft->file_id);
        $this->assertSame(0, FileItem::count());
        $this->actingAs($this->staffA)->get(route('documents.edit', $draft))->assertOk()->assertSee('Revenue policy guidelines');

        $this->actingAs($this->staffA)->put(route('documents.update', $draft), $this->composePayload(['file_id' => $file->id]))->assertSessionHasNoErrors();
        $doc = $draft->fresh();
        $this->assertSame(DocumentStatus::InProgress, $doc->status);
        $item = FileItem::sole();
        $this->assertSame([$file->id, $doc->id, 1], [$item->file_id, $item->document_id, $item->folio]);
        $this->assertStringContainsString('Filed in '.$file->file_number, $doc->movements()->reorder('id', 'desc')->first()->minute);

        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertSee($file->file_number);
    }

    public function test_the_file_number_is_printed_on_the_document(): void
    {
        $file = $this->openFile(['custodian_id' => $this->dirA->id]);
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['file_id' => $file->id]))->assertSessionHasNoErrors();
        $doc = Document::sole();

        $captured = null;
        view()->composer('pdf.document', function ($view) use (&$captured) {
            $captured ??= $view;
        });
        app(DocumentPdfService::class)->render($doc->fresh());
        $this->assertStringContainsString('File</td><td>'.$file->file_number, $captured->render());
    }

    public function test_confidential_documents_go_only_into_confidential_files(): void
    {
        $open = $this->openFile(['custodian_id' => $this->dirA->id]);
        $secret = $this->openFile(['title' => 'Staff discipline', 'classification' => 'confidential', 'custodian_id' => $this->dirA->id]);

        $this->actingAs($this->dirA)->post(route('documents.store'), $this->composePayload(['is_confidential' => '1', 'addressed_to_id' => $this->ed->id, 'file_id' => $open->id]))
            ->assertSessionHasErrors(['file_id' => 'A confidential document can only go into a confidential file.']);

        $this->actingAs($this->dirA)->post(route('documents.store'), $this->composePayload(['is_confidential' => '1', 'addressed_to_id' => $this->ed->id, 'file_id' => $secret->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($secret->id, FileItem::sole()->file_id);

        // A confidential document may be sent before its file is chosen; it is filed before closing
        $this->actingAs($this->dirA)->post(route('documents.store'), $this->composePayload(['is_confidential' => '1', 'addressed_to_id' => $this->ed->id, 'subject' => 'Second']))
            ->assertSessionHasNoErrors();
        $this->assertNull(Document::where('subject', 'Second')->sole()->file_id);
    }

    public function test_a_file_the_author_cannot_add_to_is_refused(): void
    {
        $restricted = $this->openFile(['title' => 'DIRB budget', 'classification' => 'restricted', 'directorate_id' => $this->b->id]);

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['file_id' => $restricted->id]))
            ->assertSessionHasErrors('file_id');
        $this->assertSame(0, Document::count());
    }

    public function test_nothing_is_closed_until_it_is_filed(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $file = $this->openFile(['custodian_id' => $this->dirA->id]);

        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertSee('Nothing is closed until it is in a file.');
        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'close'])
            ->assertSessionHasErrors(['file_id' => 'Choose the file it goes into before closing it.']);
        $this->assertTrue($doc->fresh()->isOpen());

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'close', 'file_id' => $file->id])->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::Closed, $doc->fresh()->status);
        $this->assertSame($file->id, $doc->fresh()->file_id);
    }

    public function test_hr_requests_go_into_the_personal_file(): void
    {
        $staff = StaffRecord::factory()->create(['user_id' => $this->staffA->id]);
        $personal = $this->openFile(['title' => 'Personal file', 'category' => 'personal', 'classification' => 'confidential',
            'staff_record_id' => $staff->id, 'custodian_id' => $this->hr->id]);

        $this->actingAs($this->staffA)->post(route('documents.store'), [
            'intent' => 'send', 'type' => 'hr_request', 'subject' => 'Correct my date of birth', 'body' => '<div>Please correct it.</div>',
            'urgency' => 'normal', 'addressed_to_id' => $this->hr->id, 'meta' => ['request_kind' => 'record_update'],
        ])->assertSessionHasNoErrors();

        $doc = Document::where('type', DocumentType::HrRequest->value)->sole();
        $this->assertSame($personal->id, $doc->file_id);
        $this->assertSame('Filed automatically in the personal file.', FileItem::sole()->notes);
    }

    public function test_switched_off_the_file_is_optional(): void
    {
        config(['eoffice.require_file' => '0']);

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload())->assertSessionHasNoErrors();
        $doc = Document::sole();
        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'close'])->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::Closed, $doc->fresh()->status);
    }

    public function test_a_logged_letter_can_be_filed_at_once_and_unfiled_letters_are_listed(): void
    {
        $file = $this->openFile(['title' => 'Correspondence with FIRS', 'directorate_id' => null]);
        $payload = [
            'external_party' => 'Federal Inland Revenue Service', 'received_at' => now()->subHour()->format('Y-m-d H:i'), 'received_via' => 'hand',
            'subject' => 'Joint tax audit', 'urgency' => 'normal', 'to_user_id' => $this->ec->id, 'combine_photos' => '1',
        ];

        $this->actingAs($this->registry)->post(route('incoming.store'), $payload + [
            'file_id' => $file->id, 'scans' => [UploadedFile::fake()->create('a.pdf', 50, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('incoming.store'), ['subject' => 'Unfiled letter'] + $payload + [
            'scans' => [UploadedFile::fake()->create('b.pdf', 50, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $this->assertSame($file->id, Document::where('subject', 'Joint tax audit')->sole()->file_id);
        $this->actingAs($this->registry)->get(route('incoming.index', ['state' => 'unfiled']))->assertOk()
            ->assertSee('Unfiled letter')->assertDontSee('Joint tax audit');
        $this->actingAs($this->registry)->get(route('dashboard'))->assertSee('Letters not yet filed');
    }
}
