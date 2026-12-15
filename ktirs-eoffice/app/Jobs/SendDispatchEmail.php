<?php

namespace App\Jobs;

use App\Mail\LetterDispatched;
use App\Models\Attachment;
use App\Models\DispatchEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Sends one logged dispatch email and records whether it went. */
class SendDispatchEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    /**
     * @param  int[]  $attachmentIds
     * @param  string[]  $leftOut
     */
    public function __construct(public int $emailId, public array $attachmentIds, public array $leftOut = []) {}

    public function handle(): void
    {
        $email = DispatchEmail::with('dispatch')->find($this->emailId);
        if (! $email || $email->status === DispatchEmail::SENT) {
            return;
        }
        $files = Attachment::whereIn('id', $this->attachmentIds)->get()->sortBy(fn ($a) => array_search($a->id, $this->attachmentIds, true))->values();

        Mail::to($email->to_email)->cc($email->cc ?? [])->send(new LetterDispatched($email->dispatch, $files->all(), $this->leftOut));

        $email->forceFill(['status' => DispatchEmail::SENT, 'sent_at' => now(), 'error' => null])->save();
    }

    public function failed(Throwable $e): void
    {
        DispatchEmail::whereKey($this->emailId)->update(['status' => DispatchEmail::FAILED, 'error' => Str::limit($e->getMessage(), 480)]);
    }
}
