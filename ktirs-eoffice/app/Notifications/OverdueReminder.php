<?php

namespace App\Notifications;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Daily digest of items a user has held longer than the SLA. */
class OverdueReminder extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, array{id:int, reference:string, subject:string, days:int}> $items */
    public function __construct(public array $items) {}

    public function via(object $notifiable): array
    {
        return $notifiable->email_notifications && $notifiable->email ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $count = count($this->items);

        return [
            'headline' => $count.' '.($count === 1 ? 'item is' : 'items are').' overdue for your action',
            'reference' => $this->items[0]['reference'] ?? null,
            'subject' => implode(', ', array_slice(array_column($this->items, 'reference'), 0, 5)).($count > 5 ? '…' : ''),
            'action' => 'overdue',
            'document_id' => $count === 1 ? $this->items[0]['id'] : null,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $org = Setting::get('org_short_name');
        $mail = (new MailMessage)
            ->subject("[{$org} e-Office] ".count($this->items).' overdue item(s) awaiting your action')
            ->greeting('Dear '.$notifiable->name.',')
            ->line('These items have been with you for longer than '.Setting::get('sla_working_days').' working days:');

        foreach (array_slice($this->items, 0, 20) as $item) {
            $mail->line('• '.$item['reference'].' — '.$item['subject'].' ('.$item['days'].' working days)');
        }

        return $mail->action('Open my inbox', route('inbox.index'));
    }
}
