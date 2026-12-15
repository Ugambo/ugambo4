<?php

namespace Tests\Feature\Sms;

use App\Enums\Rank;
use App\Enums\Urgency;
use App\Models\Directorate;
use App\Models\SmsMessage;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Documents\DocumentTestCase;

/** Text messages: opt-in on the profile, a log driver by default, a generic HTTP gateway, and only for what cannot wait. */
class SmsTest extends DocumentTestCase
{
    public function test_numbers_are_put_in_international_form(): void
    {
        $this->assertSame('2348031234567', SmsSender::normalise('0803 123 4567'));
        $this->assertSame('2348031234567', SmsSender::normalise('+234 803 123 4567'));
        $this->assertSame('2348031234567', SmsSender::normalise('002348031234567'));
        $this->assertNull(SmsSender::normalise('12345'));
        $this->assertNull(SmsSender::normalise(''));
        $this->assertNull(SmsSender::normalise(null));
    }

    public function test_the_log_driver_keeps_a_record_and_sends_nothing(): void
    {
        Http::fake();
        $message = app(SmsSender::class)->send($this->staffA, '08031234567', "Hello\n  there");

        $this->assertSame('logged', $message->status);
        $this->assertSame('2348031234567', $message->to);
        $this->assertSame('Hello there', $message->body);
        Http::assertNothingSent();

        $bad = app(SmsSender::class)->send($this->staffA, 'none', 'Hello');
        $this->assertSame('failed', $bad->status);
    }

    public function test_the_http_driver_posts_to_the_gateway_and_records_failures(): void
    {
        config(['eoffice.sms.driver' => 'http', 'eoffice.sms.http.url' => 'https://sms.example.test/send', 'eoffice.sms.http.token' => 'test-token',
            'eoffice.sms.http.text_field' => 'body']);
        Http::fake(['sms.example.test/*' => Http::sequence()->push(['ok' => true])->push('down', 503)]);

        $sent = app(SmsSender::class)->send($this->staffA, '08031234567', 'Gateway test');
        $this->assertSame('sent', $sent->status);
        Http::assertSent(fn ($r) => $r->url() === 'https://sms.example.test/send' && $r['to'] === '2348031234567'
            && $r['from'] === 'KTIRS' && $r['body'] === 'Gateway test' && $r->hasHeader('Authorization', 'Bearer test-token'));

        $failed = app(SmsSender::class)->send($this->staffA, '08031234567', 'Gateway test');
        $this->assertSame('failed', $failed->status);
        $this->assertNotEmpty($failed->error);

        config(['eoffice.sms.http.url' => null]);
        $this->assertSame('SMS_HTTP_URL is not set.', app(SmsSender::class)->send(null, '08031234567', 'x')->error);
    }

    public function test_people_opt_in_on_their_profile_with_a_valid_phone(): void
    {
        $this->actingAs($this->staffA)->patch(route('profile.update'), ['email' => $this->staffA->email, 'phone' => '', 'sms_alerts' => '1'])
            ->assertSessionHasErrors('phone');
        $this->assertFalse($this->staffA->fresh()->sms_alerts);

        $this->actingAs($this->staffA)->patch(route('profile.update'), ['email' => $this->staffA->email, 'phone' => '0803 123 4567', 'sms_alerts' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->staffA->fresh()->sms_alerts);
        $this->actingAs($this->staffA)->get(route('profile.edit'))->assertOk()->assertSee('Text me (SMS)', false);
    }

    public function test_only_urgent_documents_arriving_go_by_text_and_only_to_those_who_asked(): void
    {
        $this->staffA2->update(['sms_alerts' => true, 'phone' => '08031234567']);
        $this->staffA->update(['sms_alerts' => false, 'phone' => '08030000000']);

        $this->sent($this->hodA, $this->staffA2, ['subject' => 'Ordinary memo']);
        $this->assertSame(0, SmsMessage::count(), 'a normal memo does not go by text');

        $this->sent($this->hodA, $this->staffA2, ['subject' => 'Close the gate now', 'urgency' => Urgency::VeryUrgent]);
        $text = SmsMessage::sole();
        $this->assertSame($this->staffA2->id, $text->user_id);
        $this->assertSame('logged', $text->status);
        $this->assertStringContainsString('Close the gate now', $text->body);
        $this->assertStringContainsString('Please open your inbox', $text->body);

        $this->sent($this->hodA, $this->staffA, ['subject' => 'Urgent but not opted in', 'urgency' => Urgency::Urgent]);
        $this->assertSame(1, SmsMessage::count(), 'no text without the opt-in');

        config(['eoffice.sms.enabled' => false]);
        $this->sent($this->hodA, $this->staffA2, ['subject' => 'Switched off', 'urgency' => Urgency::Urgent]);
        $this->assertSame(1, SmsMessage::count(), 'SMS_ENABLED=false stops all texts');
    }

    public function test_a_waiting_visitor_and_a_serious_incident_go_by_text(): void
    {
        $this->ec->update(['sms_alerts' => true, 'phone' => '08031112222']);
        $pa = $this->userOfRank(Rank::Staff, ['name' => 'PA to EC', 'pa_to_id' => $this->ec->id]);

        $this->actingAs($pa)->post(route('diary.visitors.store'), ['name' => 'Alhaji Sule', 'purpose' => 'Courtesy visit'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Visitor waiting: Alhaji Sule', SmsMessage::where('user_id', $this->ec->id)->sole()->body);

        config(['eoffice.security_department' => 'SEU']);
        $seu = Directorate::factory()->create(['name' => 'Security', 'abbreviation' => 'SEU']);
        $head = $this->userOfRank(Rank::Director, ['name' => 'Head of Security', 'directorate_id' => $seu->id, 'sms_alerts' => true, 'phone' => '08033334444']);
        $seu->update(['head_user_id' => $head->id]);

        $this->actingAs($this->staffA)->post(route('security.incidents.store'), ['kind' => 'theft', 'severity' => 'low', 'occurred_at' => now()->subHour()->format('Y-m-d H:i'),
            'location' => 'Car park', 'description' => 'A side mirror was taken.'])->assertSessionHasNoErrors();
        $this->assertSame(0, SmsMessage::where('user_id', $head->id)->count(), 'a minor incident does not go by text');

        $this->actingAs($this->staffA)->post(route('security.incidents.store'), ['kind' => 'trespass', 'severity' => 'high', 'occurred_at' => now()->subHour()->format('Y-m-d H:i'),
            'location' => 'Back fence', 'description' => 'Two men climbed the fence.'])->assertSessionHasNoErrors();
        $this->assertSame(1, SmsMessage::where('user_id', $head->id)->count());
        $this->assertSame(2, SmsMessage::where('user_id', $this->ec->id)->count(), 'the EC is told of a serious incident by text too');
    }

    public function test_administrators_see_the_text_log_and_send_themselves_a_test(): void
    {
        $admin = $this->admin(['phone' => '']);
        $this->actingAs($admin)->post(route('admin.health.sms-test'))->assertSessionHasErrors('sms');

        $admin->update(['phone' => '08035556666']);
        $this->actingAs($admin)->post(route('admin.health.sms-test'))->assertSessionHas('status');
        $this->assertSame('logged', SmsMessage::where('user_id', $admin->id)->sole()->status);
        $this->actingAs($admin)->get(route('admin.health'))->assertOk()->assertSee('Text messages (SMS)')->assertSee('2348035556666')->assertSee('Logged');

        $this->actingAs($this->staffA)->post(route('admin.health.sms-test'))->assertForbidden();
    }
}
