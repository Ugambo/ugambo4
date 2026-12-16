<?php

namespace App\Console\Commands;

use App\Jobs\ExtractAttachmentText;
use App\Models\Attachment;
use App\Services\Records\TextExtractor;
use Illuminate\Console\Command;

/**
 * Reads the text of attachments uploaded before searching scans was turned
 * on (or, with --again, those where nothing could be read, e.g. once OCR has
 * been installed), so their words can be found with Search.
 */
class ReadAttachments extends Command
{
    protected $signature = 'records:read-attachments
        {--again : Also read files where no text was found before, or reading failed}
        {--limit=500 : Most files to queue in one run}
        {--now : Read them in this process instead of queuing them}';

    protected $description = 'Read the text of older attachments so they can be searched';

    public function handle(TextExtractor $extractor): int
    {
        $this->line('PDF reader: '.(TextExtractor::pdfAvailable() ? 'installed' : 'not found').' · OCR (Tesseract): '.(TextExtractor::ocrAvailable() ? 'installed' : 'not found'));
        $statuses = $this->option('again') ? [Attachment::TEXT_EMPTY, Attachment::TEXT_FAILED, Attachment::TEXT_PENDING] : [];
        $query = Attachment::query()
            ->whereNotIn('attachable_type', Attachment::UNREAD_OWNERS)
            ->where(fn ($q) => $q->whereNull('text_status')->when($statuses, fn ($w) => $w->orWhereIn('text_status', $statuses)))
            ->whereIn('mime', ['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain', 'text/csv',
                'image/png', 'image/jpeg', 'image/tiff', 'image/bmp', 'image/webp'])
            ->orderBy('id')->limit(max(1, (int) $this->option('limit')));

        $count = 0;
        foreach ($query->get() as $attachment) {
            if ($this->option('now')) {
                $extractor->run($attachment);
            } else {
                $attachment->forceFill(['text_status' => Attachment::TEXT_PENDING])->saveQuietly();
                ExtractAttachmentText::dispatch($attachment->id);
            }
            $count++;
        }
        $this->info($this->option('now') ? "Read {$count} file(s)." : "Queued {$count} file(s) to be read.");

        return self::SUCCESS;
    }
}
