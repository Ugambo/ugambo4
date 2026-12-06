<?php

namespace App\Mail;

use App\Models\Attachment as StoredFile;
use App\Models\Dispatch;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sends a signed letter to an outside addressee, with the signed PDF attached. */
class LetterDispatched extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Dispatch $dispatch, public StoredFile $file)
    {
        $this->afterCommit();
    }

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
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromStorageDisk($this->file->disk, $this->file->path)
                ->as(preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->dispatch->reference).'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
