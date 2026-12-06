<?php

namespace Tests\Feature\Documents;

use App\Models\Attachment;
use App\Models\Document;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AttachmentTest extends DocumentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_attachments_are_stored_privately_with_a_random_name_and_checksum(): void
    {
        $file = UploadedFile::fake()->create('Invoice March.pdf', 120, 'application/pdf');
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['attachments' => [$file]]))
            ->assertSessionHasNoErrors();

        $attachment = Attachment::sole();
        $this->assertSame('Invoice March.pdf', $attachment->original_name);
        $this->assertStringNotContainsString('Invoice', $attachment->path);
        $this->assertSame(64, strlen($attachment->sha256));
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertTrue($attachment->document()->is(Document::sole()));
    }

    public function test_disallowed_types_are_rejected_by_content_not_name(): void
    {
        $exe = UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload');
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['attachments' => [$exe]]))
            ->assertSessionHasErrors('attachments.0');

        // A PHP script renamed to .pdf is still not a PDF
        $tmp = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($tmp, '<?php echo "hi"; ?>');
        $fake = new UploadedFile($tmp, 'report.pdf', 'application/pdf', null, true);
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['attachments' => [$fake]]))
            ->assertSessionHasErrors('attachments.0');

        $this->assertSame(0, Attachment::count());
    }

    public function test_size_limit_from_settings(): void
    {
        Setting::put('max_upload_mb', 1);
        $big = UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf');
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['attachments' => [$big]]))
            ->assertSessionHasErrors('attachments.0');
    }

    public function test_only_people_who_can_view_the_document_can_download(): void
    {
        $file = UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf');
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['attachments' => [$file]]));
        $attachment = Attachment::sole();

        $this->actingAs($this->dirA)->get(route('attachments.show', $attachment))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->staffB)->get(route('attachments.show', $attachment))->assertForbidden();
        $this->assertDatabaseHas('activity_log', ['causer_id' => $this->dirA->id, 'description' => 'Downloaded attachment']);
    }

    public function test_attachments_on_a_minute(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $file = UploadedFile::fake()->image('photo.jpg');
        $this->actingAs($this->dirA)->post(route('documents.act', $doc), [
            'action' => 'forward', 'to_user_id' => $this->ed->id, 'minute' => 'See photo.', 'attachments' => [$file],
        ])->assertSessionHasNoErrors();

        $attachment = Attachment::sole();
        $this->assertTrue($attachment->document()->is($doc));
        $this->actingAs($this->ed)->get(route('attachments.show', ['attachment' => $attachment, 'inline' => 1]))->assertOk();
        $this->actingAs($this->staffB)->get(route('attachments.show', $attachment))->assertForbidden();
    }
}
