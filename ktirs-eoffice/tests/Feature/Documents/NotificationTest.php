<?php

namespace Tests\Feature\Documents;

use App\Enums\MovementAction;
use App\Enums\Urgency;
use App\Models\Delegation;
use App\Models\Document;
use App\Models\Setting;
use App\Notifications\DocumentActivity;
use App\Notifications\OverdueReminder;
use Illuminate\Support\Facades\Notification;

class NotificationTest extends DocumentTestCase
{
    public function test_recipient_is_notified_in_app_and_by_email_when_opted_in(): void
    {
        Notification::fake();
        $this->dirA->update(['email_notifications' => false]);

        $doc = $this->sent($this->staffA, $this->dirA);
        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'forward', 'to_user_id' => $this->ed->id]);

        Notification::assertSentTo($this->dirA, DocumentActivity::class, fn ($n, $channels) => $channels === ['database']);
        Notification::assertSentTo($this->ed, DocumentActivity::class, fn ($n, $channels) => in_array('mail', $channels, true));
        Notification::assertNotSentTo($this->staffA, DocumentActivity::class);
    }

    public function test_cc_and_author_are_told_about_approval(): void
    {
        Notification::fake();
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->flow()->addCopies($doc, $this->staffA, [$this->staffB->id]);
        Notification::assertSentTo($this->staffB, DocumentActivity::class);

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'approve', 'signing_secret' => 'Password123']);
        Notification::assertSentTo($this->staffA, DocumentActivity::class);
    }

    public function test_delegates_get_their_principals_notifications_except_confidential(): void
    {
        Notification::fake();
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true]);

        $this->sent($this->staffA, $this->dirA);
        Notification::assertSentTo($this->staffA2, DocumentActivity::class);

        Notification::fake();
        $this->sent($this->staffA, $this->dirA, ['is_confidential' => true]);
        Notification::assertNotSentTo($this->staffA2, DocumentActivity::class);
    }

    public function test_confidential_subject_is_masked_in_notifications(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['subject' => 'Disciplinary case X', 'is_confidential' => true]);
        $data = (new DocumentActivity($doc, MovementAction::Sent, $this->staffA, $this->staffA))->toArray($this->dirA);
        $this->assertStringNotContainsString('Disciplinary', $data['subject']);
    }

    public function test_bell_lists_unread_and_opening_marks_read(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['subject' => 'Bell subject']);
        $this->assertSame(1, $this->dirA->unreadNotifications()->count());

        $this->actingAs($this->dirA)->get(route('dashboard'))->assertSee('Bell subject');
        $this->actingAs($this->dirA)->get(route('notifications.index'))->assertOk()->assertSee('Bell subject');

        $id = $this->dirA->unreadNotifications()->first()->id;
        $this->actingAs($this->dirA)->get(route('notifications.open', $id))->assertRedirect(route('documents.show', $doc));
        $this->assertSame(0, $this->dirA->unreadNotifications()->count());

        $this->actingAs($this->staffB)->get(route('notifications.open', $id))->assertNotFound();
    }

    public function test_overdue_reminders_go_to_holders_past_the_sla(): void
    {
        Notification::fake();
        Setting::put('sla_working_days', 3);

        $this->travelTo(now()->startOfWeek()->setTime(9, 0)); // Monday
        $old = $this->sent($this->staffA, $this->dirA, ['subject' => 'Old one']);
        $this->travel(2)->days();
        $this->sent($this->staffB, $this->dirB, ['subject' => 'Recent one']);

        $this->travelTo(now()->startOfWeek()->addDays(4)->setTime(7, 30)); // Friday: 4 working days after Monday
        $this->assertTrue($old->fresh()->isOverdue());
        $this->assertSame(1, Document::overdue()->count());

        $this->artisan('eoffice:overdue-reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OverdueReminder::class);
        Notification::assertNotSentTo($this->dirB, OverdueReminder::class);
    }

    public function test_overdue_scope_agrees_with_working_day_count_across_weekends_and_holidays(): void
    {
        $this->travelTo(now()->startOfWeek()->addDays(3)->setTime(10, 0)); // Thursday
        $doc = $this->sent($this->staffA, $this->dirA);
        Setting::put('public_holidays', now()->addDays(4)->toDateString()); // next Monday

        foreach (range(1, 12) as $day) {
            $this->travel(1)->days();
            $this->assertSame($doc->fresh()->isOverdue(3), Document::overdue(3)->whereKey($doc->id)->exists(), 'day '.$day);
        }
    }

    public function test_inbox_shows_most_urgent_first_then_oldest(): void
    {
        $this->travelTo(now()->subDays(3));
        $this->sent($this->staffA, $this->dirA, ['subject' => 'Old normal']);
        $this->travelBack();
        $this->sent($this->staffA, $this->dirA, ['subject' => 'New very urgent', 'urgency' => Urgency::VeryUrgent]);
        $this->sent($this->staffA, $this->dirA, ['subject' => 'New normal']);
        $this->sent($this->staffA, $this->dirA, ['subject' => 'New urgent', 'urgency' => Urgency::Urgent]);

        $this->actingAs($this->dirA)->get(route('inbox.index'))
            ->assertSeeInOrder(['New very urgent', 'New urgent', 'Old normal', 'New normal']);
    }

    public function test_lists_and_dashboard_render_for_every_rank(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['addressed_to_id' => $this->ec->id]);
        $this->flow()->forward($doc, $this->dirA, $this->dirA, $this->ec, 'Up');

        foreach ([$this->ec, $this->ed, $this->dirA, $this->hodA, $this->staffA, $this->hr] as $user) {
            foreach (['dashboard', 'inbox.index', 'sent.index', 'drafts.index', 'copied.index', 'search.index', 'notifications.index'] as $route) {
                $this->actingAs($user)->get(route($route))->assertOk();
            }
        }
        $this->actingAs($this->ec)->get(route('dashboard'))->assertSee('Organisation-wide')->assertSee('Directorate A');
    }
}
