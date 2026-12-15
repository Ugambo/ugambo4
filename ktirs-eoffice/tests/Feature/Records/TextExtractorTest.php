<?php

namespace Tests\Feature\Records;

use App\Models\Attachment;
use App\Services\Records\TextExtractor;
use App\Support\Attachments;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;
use ZipArchive;

class TextExtractorTest extends DocumentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['eoffice.scan_text_enabled' => '1']);
    }

    private function attach(string $bytes, string $name, string $mime): Attachment
    {
        return Attachments::storeBytes($bytes, $name, $mime, $this->sent($this->staffA, $this->dirA, ['subject' => 'Assessment papers']), $this->staffA)->fresh();
    }

    public function test_a_pdf_with_text_is_read_when_it_is_uploaded(): void
    {
        if (! TextExtractor::pdfAvailable()) {
            $this->markTestSkipped('pdftotext is not installed here.');
        }
        $pdf = Pdf::loadHTML('<p>Notice of additional assessment issued to Orchid Farms Limited for 2024.</p>')->output();
        $a = $this->attach($pdf, 'notice.pdf', 'application/pdf');

        $this->assertSame(Attachment::TEXT_DONE, $a->text_status);
        $this->assertSame('pdf', $a->text_method);
        $this->assertStringContainsString('Orchid Farms Limited', $a->text);
        $this->assertNotNull($a->text_extracted_at);

        // The words of the attachment find its document
        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'orchid farms']))->assertOk()->assertSee('Assessment papers')->assertSee('In notice.pdf');
    }

    public function test_a_word_file_and_a_text_file_are_read(): void
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .'<w:p><w:r><w:t>Minutes of the tenders board meeting</w:t></w:r></w:p><w:p><w:r><w:t>Supply of printing paper</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $docx = $this->attach((string) file_get_contents($zipPath), 'minutes.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        @unlink($zipPath);

        $this->assertSame(Attachment::TEXT_DONE, $docx->text_status);
        $this->assertSame('docx', $docx->text_method);
        $this->assertStringContainsString('tenders board meeting', $docx->text);
        $this->assertStringContainsString('printing paper', $docx->text);

        $plain = $this->attach("List of vehicles due for licence renewal\x07 this month", 'list.txt', 'text/plain');
        $this->assertSame('plain', $plain->text_method);
        $this->assertStringNotContainsString("\x07", $plain->text);
    }

    public function test_a_scanned_image_is_read_with_ocr_when_it_is_installed_and_left_alone_when_it_is_not(): void
    {
        config(['eoffice.tesseract_binary' => '']);
        $without = $this->attach('fake-image-bytes', 'scan.png', 'image/png');
        $this->assertSame(Attachment::TEXT_EMPTY, $without->text_status);
        $this->assertNull($without->text);

        config(['eoffice.tesseract_binary' => '/bin/true']);   // any program; its output is faked
        Process::fake(['*' => Process::result('Demand notice served on Delta Builders Limited')]);
        $with = $this->attach('fake-image-bytes', 'scan2.png', 'image/png');
        $this->assertSame(Attachment::TEXT_DONE, $with->text_status);
        $this->assertSame('ocr', $with->text_method);
        $this->assertStringContainsString('Delta Builders', $with->text);
        Process::assertRan(fn ($process) => in_array('stdout', (array) $process->command, true));
    }

    public function test_nothing_is_read_when_the_feature_is_off_and_older_files_are_read_by_the_command(): void
    {
        config(['eoffice.scan_text_enabled' => '0']);
        $old = $this->attach('Register of staff postings for the third quarter', 'postings.txt', 'text/plain');
        $this->assertNull($old->text_status);
        $zip = $this->attach('PK-not-really', 'archive.zip', 'application/zip');

        $this->artisan('records:read-attachments', ['--now' => true])->assertSuccessful();
        $this->assertSame(Attachment::TEXT_DONE, $old->fresh()->text_status);
        $this->assertNull($zip->fresh()->text_status);   // not a kind that can be read

        // Without --now the files are queued (the test queue runs them at once)
        $other = $this->attach('Annual leave roster for the registry unit', 'roster.txt', 'text/plain');
        $this->artisan('records:read-attachments')->assertSuccessful();
        $this->assertSame(Attachment::TEXT_DONE, $other->fresh()->text_status);
    }

    public function test_the_text_never_leaves_in_json_and_a_missing_file_is_marked_failed(): void
    {
        $a = $this->attach('Payment schedule for contractors and suppliers', 'pay.txt', 'text/plain');
        $this->assertArrayNotHasKey('text', $a->toArray());

        Storage::disk($a->disk)->delete($a->path);
        app(TextExtractor::class)->run($a);
        $this->assertSame(Attachment::TEXT_FAILED, $a->fresh()->text_status);
    }
}
