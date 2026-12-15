<?php

namespace App\Jobs;

use App\Models\Attachment;
use App\Services\Records\TextExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Reads an attachment's text in the background (OCR of a long scan can take minutes). */
class ExtractAttachmentText implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    /** On its own queue, so a long scan never holds up emails and notifications. */
    public function __construct(public int $attachmentId)
    {
        $this->onQueue('text');
    }

    public function handle(TextExtractor $extractor): void
    {
        $attachment = Attachment::find($this->attachmentId);
        if ($attachment) {
            $extractor->run($attachment);
        }
    }

    public function failed(): void
    {
        Attachment::whereKey($this->attachmentId)->where('text_status', Attachment::TEXT_PENDING)
            ->update(['text_status' => Attachment::TEXT_FAILED, 'text_extracted_at' => now()]);
    }
}
