<?php

namespace App\Mail;

use App\Models\Attachment as StoredFile;
use App\Models\Dispatch;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sends a signed letter to an outside addressee: the signed PDF first, then
 * any enclosures. Sent from the SendDispatchEmail job, which logs the result.
 */
class LetterDispatched extends Mailable
{
    /**
     * @param  StoredFile[]  $files  the signed PDF first
     * @param  string[]  $leftOut  enclosures too large to attach
     */
    public function __construct(public Dispatch $dispatch, public array $files, public array $leftOut = []) {}

    public function envelope(): Envelope
    {
        $orgEmail = Setting::get('org_email');

        return new Envelope(
            subject: $this->dispatch->subject.' (Ref: '.$this->dispatch->reference.')',
            replyTo: $orgEmail ? [new Address($orgEmail, (string) Setting::get('org_name'))] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.letter-dispatched', with: [
            'dispatch' => $this->dispatch,
            'org' => (string) Setting::get('org_name'),
            'orgEmail' => Setting::get('org_email'),
            'enclosures' => array_map(fn (StoredFile $f) => $f->original_name, array_slice($this->files, 1)),
            'leftOut' => $this->leftOut,
        ]);
    }

    public function attachments(): array
    {
        return collect($this->files)->map(fn (StoredFile $file, int $i) => Attachment::fromStorageDisk($file->disk, $file->path)
            ->as($i === 0 ? preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->dispatch->reference).'.pdf' : preg_replace('/[^A-Za-z0-9 ._()-]+/', '-', $file->original_name))
            ->withMime($file->mime))->all();
    }
}
