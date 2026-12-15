<?php

namespace App\Notifications;

use App\Enums\MovementAction;
use App\Enums\Urgency;
use App\Models\Document;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * In-app (always) and email (if the user chose it) notice about a document:
 * received, returned, clarification requested, approved, rejected, noted/closed,
 * commented, or copied. Sent through the database queue, processed by cron.
 * Confidential subjects and minutes are never put in emails.
 */
class DocumentActivity extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Document $document,
        public ?MovementAction $action,
        public User $principal,
        public User $actor,
        public ?string $minute = null,
        public ?User $intendedFor = null,
        public bool $copied = false,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        $via = $notifiable->email_notifications && $notifiable->email ? ['database', 'mail'] : ['database'];

        return $this->textWorthy() && SmsChannel::wants($notifiable) ? [...$via, SmsChannel::class] : $via;
    }

    /** An urgent or very urgent document arriving in someone's inbox also goes by text message, if they asked for them. */
    public function textWorthy(): bool
    {
        return ! $this->copied && $this->document->urgency !== Urgency::Normal
            && in_array($this->action, [MovementAction::Sent, MovementAction::Forwarded, MovementAction::HandedOver, MovementAction::Received], true);
    }

    public function toSms(object $notifiable): string
    {
        return Setting::get('org_short_name').' e-Office: '.$this->document->urgency->label().' '.mb_strtolower($this->document->type->label())
            .' from '.$this->byLabel().': '.Str::limit($this->safeSubject(), 90).' ('.$this->document->reference.'). Please open your inbox.';
    }

    public function headline(): string
    {
        $type = $this->document->type->label();
        $by = $this->byLabel();

        if ($this->copied) {
            return "{$by} copied you on a {$type}";
        }

        return match ($this->action) {
            MovementAction::Sent, MovementAction::Forwarded => "{$type} received from {$by}",
            MovementAction::Returned => "{$type} returned to you by {$by}",
            MovementAction::ClarificationRequested => "{$by} requests clarification on a {$type}",
            MovementAction::Approved => "Your {$type} was approved by {$by}",
            MovementAction::Rejected => "Your {$type} was rejected by {$by}",
            MovementAction::Noted => "Your {$type} was noted by {$by}",
            MovementAction::Closed => "Your {$type} was closed and filed by {$by}",
            MovementAction::Commented => "{$by} commented on a {$type} you hold",
            MovementAction::HandedOver => "{$type} handed over to you by {$by}",
            MovementAction::LeaveGranted => "Your leave was granted by {$by}",
            MovementAction::Received => "New incoming letter, logged by Registry ({$by})",
            MovementAction::SentForDispatch => "Your letter was sent to Registry for dispatch by {$by}",
            MovementAction::Dispatched => "Your letter was dispatched by Registry ({$by})",
            default => "{$type} update from {$by}",
        };
    }

    private function byLabel(): string
    {
        return $this->actor->is($this->principal)
            ? $this->principal->name
            : $this->actor->name.' (for '.$this->principal->name.')';
    }

    private function safeSubject(): string
    {
        return $this->document->is_confidential ? 'Confidential document' : $this->document->subject;
    }

    public function toArray(object $notifiable): array
    {
        $forOther = $this->intendedFor && $this->intendedFor->id !== $notifiable->id;

        return [
            'document_id' => $this->document->id,
            'reference' => $this->document->reference,
            'subject' => $this->safeSubject(),
            'headline' => $this->headline().($forOther ? ' — for '.$this->intendedFor->name : ''),
            'action' => $this->copied ? 'copied' : $this->action?->value,
            'urgency' => $this->document->urgency->value,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $org = Setting::get('org_short_name');

        $mail = (new MailMessage)
            ->subject("[{$org} e-Office] ".$data['headline'].' – '.$this->document->reference)
            ->greeting('Dear '.$notifiable->name.',')
            ->line($data['headline'].'.')
            ->line('Reference: '.$this->document->reference)
            ->line('Subject: '.$data['subject'])
            ->line('Urgency: '.$this->document->urgency->label());

        if ($this->minute && ! $this->document->is_confidential) {
            $mail->line('Minute: "'.Str::limit($this->minute, 300).'"');
        }

        return $mail->action('Open in e-Office', route('documents.show', $this->document))
            ->line('Please do not reply to this email. Act on the document in the e-Office.');
    }
}
