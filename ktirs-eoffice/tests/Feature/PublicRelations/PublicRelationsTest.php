<?php

namespace Tests\Feature\PublicRelations;

use App\Enums\PrCampaignStatus;
use App\Enums\PressReleaseStatus;
use App\Enums\PrRequestStatus;
use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\MediaCoverage;
use App\Models\PrCalendarItem;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PrRequest;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/** A unit PRU stands in for Public Relations: its head and a PR officer. Directorate A asks for things. */
class PublicRelationsTest extends DocumentTestCase
{
    private Directorate $pru;

    private User $head;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.pr_department' => 'PRU']);
        $this->pru = Directorate::factory()->create(['name' => 'Public Relations', 'abbreviation' => 'PRU']);
        $this->head = $this->userOfRank(Rank::Director, ['name' => 'Head of PR', 'directorate_id' => $this->pru->id]);
        $this->pru->update(['head_user_id' => $this->head->id]);
        $this->officer = $this->userOfRank(Rank::Staff, ['name' => 'PR Officer', 'directorate_id' => $this->pru->id])->assignRole(Roles::PR_OFFICER);
    }

    private function release(array $overrides = []): PressRelease
    {
        $this->actingAs($this->officer)->post(route('pr.releases.store'), array_merge([
            'title' => 'KTIRS extends filing deadline', 'body' => '<div>Katsina: the deadline is extended.</div><script>alert(1)</script>',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return PressRelease::latest('id')->first();
    }

    public function test_a_unit_asks_pr_and_the_request_is_answered_by_an_issued_release(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->post(route('pr.requests.store'), [
            'kind' => 'press_release', 'subject' => 'New office hours', 'details' => 'Tell the public about the new hours.', 'needed_by' => '2026-12-10',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $request = PrRequest::sole();
        $this->assertStringContainsString('/PRU/PRQ/2026/0001', $request->number);
        $this->assertSame($this->a->id, $request->directorate_id);
        Notification::assertSentTo([$this->officer, $this->head], OfficeNotice::class);

        // The requester and the head of their directorate see it; another directorate does not
        $this->actingAs($this->dirA)->get(route('pr.requests.show', $request))->assertOk();
        $this->actingAs($this->staffB)->get(route('pr.requests.show', $request))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('pr.requests.index'))->assertOk()->assertDontSee($request->number);

        // Answered by a press release, approved by the EC, issued
        $this->actingAs($this->officer)->post(route('pr.releases.store'), ['title' => 'New opening hours', 'body' => '<div>Text</div>', 'request_id' => $request->id])->assertSessionHasNoErrors();
        $release = PressRelease::latest('id')->first();
        $this->assertSame(PrRequestStatus::Accepted, $request->fresh()->status);
        $this->assertSame($release->id, $request->fresh()->press_release_id);

        $this->actingAs($this->officer)->post(route('pr.releases.submit', $release))->assertSessionHasNoErrors();
        $this->assertSame($this->ec->id, $release->fresh()->approver_id);
        $this->actingAs($this->head)->post(route('pr.releases.decide', $release), ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($this->ec)->post(route('pr.releases.decide', $release), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('pr.releases.issue', $release), ['outlets' => "Radio Katsina\nVision FM"])->assertSessionHasNoErrors();

        $release->refresh();
        $this->assertSame(PressReleaseStatus::Issued, $release->status);
        $this->assertSame(['Radio Katsina', 'Vision FM'], $release->outlets);
        $this->assertSame($this->head->id, $release->signed_by);
        $this->assertSame(PrRequestStatus::Done, $request->fresh()->status);
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'done'));

        // All staff read an issued release, and its PDF
        $this->actingAs($this->staffB)->get(route('pr.releases.show', $release))->assertOk()->assertSee('New opening hours')->assertDontSee('Write a message');
        $this->actingAs($this->staffB)->get(route('pr.releases.pdf', $release))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertNoticeLinksBuild();
    }

    public function test_drafts_are_cleaned_hidden_from_staff_and_returned_releases_need_a_note(): void
    {
        $release = $this->release();
        $this->assertStringNotContainsString('<script', $release->body);
        $this->actingAs($this->staffA)->get(route('pr.releases.show', $release))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('pr.releases.index'))->assertOk()->assertDontSee('KTIRS extends filing deadline');
        $this->actingAs($this->staffA)->get(route('pr.releases.create'))->assertForbidden();

        $this->actingAs($this->officer)->post(route('pr.releases.submit', $release))->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->put(route('pr.releases.update', $release), ['title' => 'Changed', 'body' => 'x'])->assertSessionHasErrors('title');
        $this->actingAs($this->ec)->post(route('pr.releases.decide', $release), ['decision' => 'return'])->assertSessionHasErrors('note');
        $this->actingAs($this->ec)->post(route('pr.releases.decide', $release), ['decision' => 'return', 'note' => 'Add the new date.'])->assertSessionHasNoErrors();
        $this->assertSame(PressReleaseStatus::Returned, $release->fresh()->status);
        $this->actingAs($this->officer)->put(route('pr.releases.update', $release), ['title' => 'Changed', 'body' => '<div>New date</div>'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('pr.releases.issue', $release), [])->assertSessionHasErrors('outlets');
    }

    public function test_the_head_approves_releases_when_settings_say_so_but_not_their_own(): void
    {
        Setting::put('press_release_approver', 'head');
        $byOfficer = $this->release();
        $this->actingAs($this->officer)->post(route('pr.releases.submit', $byOfficer));
        $this->assertSame($this->head->id, $byOfficer->fresh()->approver_id);

        $this->actingAs($this->head)->post(route('pr.releases.store'), ['title' => 'By the head', 'body' => '<div>x</div>'])->assertSessionHasNoErrors();
        $byHead = PressRelease::latest('id')->first();
        $this->actingAs($this->head)->post(route('pr.releases.submit', $byHead));
        $this->assertSame($this->ec->id, $byHead->fresh()->approver_id);
    }

    public function test_a_campaign_is_approved_by_the_ec_and_cancelling_it_cancels_its_planned_items(): void
    {
        $payload = ['title' => 'Pay on time', 'objective' => 'Remind traders.', 'channels' => ['radio', 'social_media'],
            'starts_on' => '2026-12-08', 'ends_on' => '2026-12-31', 'budget' => '500000'];
        $this->actingAs($this->officer)->post(route('pr.campaigns.store'), array_merge($payload, ['channels' => []]))->assertSessionHasErrors('channels');
        $this->actingAs($this->officer)->post(route('pr.campaigns.store'), $payload)->assertSessionHasNoErrors();
        $campaign = PrCampaign::sole();
        $this->assertSame(['Radio', 'Social media'], $campaign->channelLabels());

        $this->actingAs($this->officer)->post(route('pr.calendar.store'), ['happens_on' => '2026-12-09', 'time' => '08:15', 'channel' => 'radio',
            'title' => 'Jingle', 'outlet' => 'Radio Katsina', 'campaign_id' => $campaign->id, 'assigned_to' => $this->officer->id])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('pr.calendar.store'), ['happens_on' => '2026-12-09', 'channel' => 'radio', 'title' => 'x', 'assigned_to' => $this->staffA->id])
            ->assertSessionHasErrors('assigned_to');

        $this->actingAs($this->officer)->post(route('pr.campaigns.submit', $campaign))->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('pr.campaigns.decide', $campaign), ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($this->ec)->post(route('pr.campaigns.decide', $campaign), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(PrCampaignStatus::Approved, $campaign->fresh()->status);

        // Staff do not see campaigns; the EC does
        $this->actingAs($this->staffA)->get(route('pr.campaigns.show', $campaign))->assertForbidden();
        $this->actingAs($this->ec)->get(route('pr.campaigns.show', $campaign))->assertOk()->assertSee('Jingle');

        $this->actingAs($this->officer)->post(route('pr.campaigns.cancel', $campaign), ['note' => 'Budget withdrawn'])->assertSessionHasNoErrors();
        $this->assertSame(PrCampaignStatus::Cancelled, $campaign->fresh()->status);
        $this->assertSame('cancelled', PrCalendarItem::sole()->status);
    }

    public function test_negative_coverage_tells_the_ec_and_head_and_a_response_is_recorded(): void
    {
        Notification::fake();
        $this->actingAs($this->officer)->post(route('pr.coverage.store'), ['published_on' => '2026-12-06', 'outlet' => 'A newspaper', 'medium' => 'newspaper',
            'headline' => 'Complaints about levies', 'tone' => 'negative', 'needs_response' => '1'])->assertSessionHasNoErrors();
        $story = MediaCoverage::sole();
        $this->assertSame('needed', $story->response_status);
        Notification::assertSentTo([$this->ec, $this->head], OfficeNotice::class, fn ($n) => $n->headline === 'Negative media coverage');

        // Directors read coverage; staff do not
        $this->actingAs($this->dirA)->get(route('pr.coverage.show', $story))->assertOk();
        $this->actingAs($this->staffA)->get(route('pr.coverage.index'))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('pr.coverage.respond', $story), ['response_note' => 'x'])->assertForbidden();

        $this->actingAs($this->officer)->post(route('pr.coverage.respond', $story), ['response_note' => 'Rejoinder sent.'])->assertSessionHasNoErrors();
        $this->assertSame('done', $story->fresh()->response_status);
    }

    public function test_reminders_and_reports(): void
    {
        Notification::fake();
        $this->actingAs($this->staffA)->post(route('pr.requests.store'), ['kind' => 'publicity', 'subject' => 'Old request', 'details' => 'x']);
        PrCalendarItem::forceCreate(['happens_on' => '2026-12-08', 'channel' => 'radio', 'title' => 'Tomorrow jingle', 'assigned_to' => $this->officer->id, 'status' => 'planned', 'created_by' => $this->head->id]);
        $this->travelTo('2026-12-10 09:00');

        $this->artisan('pr:reminders')->assertSuccessful();
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'Public Relations: waiting' && str_contains($n->detail, 'not taken up'));
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => $n->headline === 'Publication calendar' && str_contains($n->detail, 'not yet recorded'));

        foreach (['releases', 'requests', 'coverage', 'campaigns'] as $report) {
            $this->actingAs($this->head)->get(route('pr.reports', ['report' => $report]))->assertOk();
        }
        $this->actingAs($this->head)->get(route('pr.reports', ['report' => 'requests', 'export' => 'csv']))->assertOk();
        $this->actingAs($this->dirA)->get(route('pr.reports'))->assertForbidden();
    }
}
