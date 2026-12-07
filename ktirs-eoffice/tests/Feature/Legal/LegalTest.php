<?php

namespace Tests\Feature\Legal;

use App\Enums\AdviceStatus;
use App\Enums\EnforcementStatus;
use App\Enums\LegalMatterKind;
use App\Enums\MatterStatus;
use App\Enums\Rank;
use App\Models\EnforcementCase;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalMatter;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\TaxAudit\EnforcementService;
use App\Support\LegalAccess;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Directorate B stands in for Legal Services: its Director is the legal manager and Staff B a legal
 * officer. Directorate A stands in for Tax Audit & Compliance (Staff A is a tax auditor). Staff A2
 * asks Legal for advice; Director A, as head of A, sees the requests from A.
 */
class LegalTest extends DocumentTestCase
{
    private User $officer;

    private User $auditor;

    private User $internalAuditor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.legal_department' => 'DIRB', 'eoffice.tax_audit_department' => 'DIRA']);
        $this->officer = $this->staffB->assignRole(Roles::LEGAL_OFFICER);
        $this->auditor = $this->staffA->assignRole(Roles::TAX_AUDITOR);
        $this->internalAuditor = $this->userOfRank(Rank::Staff, ['name' => 'Internal Auditor'])->assignRole(Roles::AUDITOR);
    }

    private function matterPayload(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'tax_recovery', 'our_side' => 'claimant', 'title' => 'KTIRS v. Sample Mills Ltd', 'other_party' => 'Sample Mills Ltd',
            'court' => 'High Court of Katsina State', 'amount_claimed' => 5_000_000, 'summary' => 'Unpaid PAYE for 2024.',
        ], $overrides);
    }

    private function openMatter(User $by, array $overrides = []): LegalMatter
    {
        $this->actingAs($by)->post(route('legal.matters.store'), $this->matterPayload($overrides))->assertRedirect()->assertSessionHasNoErrors();

        return LegalMatter::latest('id')->first();
    }

    private function ask(User $who, array $overrides = []): LegalAdviceRequest
    {
        $this->actingAs($who)->post(route('legal.advice.store'), array_merge([
            'kind' => 'opinion', 'subject' => 'May we assess the parent company?', 'details' => 'Staff here are paid from Lagos.',
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return LegalAdviceRequest::latest('id')->first();
    }

    public function test_a_matter_goes_from_filing_through_hearings_and_judgment_to_closing(): void
    {
        Notification::fake();
        $matter = $this->openMatter($this->officer, ['filed_on' => '2026-11-30', 'suit_number' => 'KTH/1/2026', 'first_hearing_on' => '2026-12-09', 'first_business' => 'Mention']);
        $this->assertStringStartsWith('KTIRS/DIRB/MAT/2026/', $matter->number);
        $this->assertSame(MatterStatus::InCourt, $matter->status);
        $this->assertTrue($matter->counsel->is($this->officer));
        $this->assertSame('2026-12-09', $matter->next_hearing_on->toDateString());
        $hearing = $matter->hearings()->first();

        // A sitting is recorded on or after its date; an adjournment sets the next one
        $this->post(route('legal.matters.record', [$matter, $hearing]), ['outcome' => 'Too early'])->assertSessionHasErrors('outcome');
        $this->travelTo('2026-12-09 15:00');
        $this->post(route('legal.matters.record', [$matter, $hearing]), ['outcome' => 'Served; adjourned.', 'adjourned_to' => '2026-12-08'])->assertSessionHasErrors('adjourned_to');
        $this->post(route('legal.matters.record', [$matter, $hearing]), ['outcome' => 'Served; adjourned.', 'adjourned_to' => '2027-01-13', 'next_business' => 'Hearing'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-13', $matter->fresh()->next_hearing_on->toDateString());
        $this->assertSame(2, $matter->hearings()->count());
        $this->post(route('legal.matters.schedule', $matter), ['sits_on' => '2026-12-01', 'business' => 'Mention'])->assertSessionHasErrors('sits_on');
        $next = $matter->hearings()->whereNull('recorded_at')->first();
        $this->post(route('legal.matters.move', [$matter, $next]), ['sits_on' => '2027-01-20', 'reason' => 'Judge on leave.'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-20', $matter->fresh()->next_hearing_on->toDateString());

        // Judgment, money received, then a manager closes it
        $this->travelTo('2027-01-20 15:00');
        $this->post(route('legal.matters.record', [$matter, $next->fresh()]), ['outcome' => 'Judgment delivered.'])->assertSessionHasNoErrors();
        $this->post(route('legal.matters.judgment', $matter), ['judgment_on' => '2027-01-20', 'result' => 'for', 'amount' => 5_000_000, 'summary' => 'Claim granted.'])->assertSessionHasNoErrors();
        $this->assertSame(MatterStatus::Judgment, $matter->fresh()->status);
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Judgment'));
        $this->post(route('legal.matters.recovery', $matter), ['amount' => 2_000_000, 'received_on' => '2027-01-21', 'reference' => 'RRR-1'])->assertSessionHasErrors('received_on');
        $this->post(route('legal.matters.recovery', $matter), ['amount' => 2_000_000, 'received_on' => '2027-01-20', 'reference' => 'RRR-1'])->assertSessionHasNoErrors();
        $this->assertEquals(2_000_000, $matter->fresh()->recovered());
        $this->assertEquals(3_000_000, $matter->fresh()->outstanding());
        $this->post(route('legal.matters.schedule', $matter), ['sits_on' => '2027-02-10', 'business' => 'Report on enforcement'])->assertSessionHasNoErrors();

        $this->post(route('legal.matters.close', $matter), ['outcome' => 'won', 'note' => 'Balance written off.'])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('legal.matters.close', $matter), ['outcome' => 'won', 'note' => 'Judgment enforced in part.'])->assertSessionHasNoErrors();
        $matter->refresh();
        $this->assertSame(MatterStatus::Closed, $matter->status);
        $this->assertNull($matter->next_hearing_on);
        $this->assertSame(0, $matter->hearings()->whereNull('recorded_at')->count(), 'Future sittings go when the matter closes.');
        $this->post(route('legal.matters.reopen', $matter), ['reason' => 'Garnishee proceedings.'])->assertSessionHasNoErrors();
        $this->assertSame(MatterStatus::Judgment, $matter->fresh()->status);
        $this->assertGreaterThanOrEqual(8, $matter->events()->count());

        $this->get(route('legal.matters.show', $matter))->assertOk()->assertSee('KTIRS v. Sample Mills Ltd')->assertSee('Garnishee proceedings.');
    }

    public function test_an_appeal_and_matters_with_no_date(): void
    {
        $matter = $this->openMatter($this->officer, ['kind' => 'tat_appeal', 'our_side' => 'defendant', 'title' => 'Sample Ltd v. KTIRS', 'filed_on' => '2026-10-01', 'suit_number' => 'TAT/1']);
        $this->post(route('legal.matters.appeal', $matter), ['by' => 'them', 'court' => 'Federal High Court', 'suit_number' => 'FHC/1', 'filed_on' => '2026-12-01'])->assertSessionHasErrors('court');
        $this->post(route('legal.matters.judgment', $matter), ['judgment_on' => '2026-11-20', 'result' => 'for', 'summary' => 'Assessment confirmed.'])->assertSessionHasNoErrors();
        $this->post(route('legal.matters.appeal', $matter), ['by' => 'them', 'court' => 'Federal High Court', 'suit_number' => 'FHC/1', 'filed_on' => '2026-11-19'])->assertSessionHasErrors('filed_on');
        $this->post(route('legal.matters.appeal', $matter), ['by' => 'them', 'court' => 'Federal High Court', 'suit_number' => 'FHC/1', 'filed_on' => '2026-12-01'])->assertSessionHasNoErrors();
        $matter->refresh();
        $this->assertSame(MatterStatus::Appeal, $matter->status);
        $this->assertSame('Federal High Court', $matter->court);
        $this->assertTrue(LegalMatter::withoutDate()->whereKey($matter->id)->exists());
        $this->post(route('legal.matters.recovery', $matter), ['amount' => 10, 'received_on' => '2026-12-01', 'reference' => 'X'])->assertSessionHasErrors('amount');
        $this->get(route('legal.matters.index', ['status' => 'nodate']))->assertOk()->assertSee('Sample Ltd v. KTIRS');
    }

    public function test_a_referral_from_tax_audit_becomes_a_matter_and_tax_audit_is_kept_informed(): void
    {
        Notification::fake();
        $enforcement = app(EnforcementService::class);
        $case = $enforcement->open(['business_name' => 'Refusing Shop', 'address' => 'Market', 'finding' => 'unregistered', 'visited_on' => '2026-11-20', 'follow_up_on' => '2026-12-01'], $this->auditor);
        $enforcement->resolve($case, EnforcementStatus::Legal, 'Refused to register.', $this->auditor);
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => $n->route === 'legal.referrals');

        $this->actingAs($this->officer)->get(route('legal.referrals'))->assertOk()->assertSee('Refusing Shop');
        $this->actingAs($this->auditor)->get(route('legal.referrals'))->assertForbidden();
        $this->actingAs($this->officer)->get(route('legal.matters.create', ['enforcement_case' => $case->id]))->assertOk()->assertSee('Refusing Shop');
        $matter = $this->openMatter($this->officer, ['title' => 'KTIRS v. Refusing Shop', 'other_party' => 'Refusing Shop', 'enforcement_case_id' => $case->id]);
        $this->assertTrue($matter->fromReferral());
        $this->assertSame(0, EnforcementCase::whereKey($case->id)->whereIn('id', LegalAccess::enforcementReferrals()->select('id'))->count());
        $this->post(route('legal.matters.store'), $this->matterPayload(['enforcement_case_id' => $case->id]))->assertSessionHasErrors('enforcement_case_id');

        // Payments on referrals are recorded by Tax Audit on the case, not here
        $this->post(route('legal.matters.file', $matter), ['filed_on' => '2026-12-07', 'suit_number' => 'MC/9'])->assertSessionHasNoErrors();
        $this->post(route('legal.matters.judgment', $matter), ['judgment_on' => '2026-12-07', 'result' => 'for', 'summary' => 'Ordered to register and pay.'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->auditor, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Judgment on your referral'));
        $this->post(route('legal.matters.recovery', $matter), ['amount' => 10, 'received_on' => '2026-12-07', 'reference' => 'X'])->assertSessionHasErrors('amount');

        // Tax Audit sees the matter on its referral, and its case shows the link; other matters stay with Legal
        $other = $this->openMatter($this->officer, ['title' => 'Staff v. KTIRS', 'kind' => 'employment', 'our_side' => 'defendant']);
        $this->actingAs($this->auditor)->get(route('legal.matters.show', $matter))->assertOk();
        $this->get(route('legal.matters.show', $other))->assertForbidden();
        $this->get(route('tax-audit.enforcement.show', $case))->assertOk()->assertSee($matter->number);
    }

    public function test_access_keeps_legal_work_privileged(): void
    {
        $matter = $this->openMatter($this->officer, ['directorate_id' => $this->a->id]);
        $request = $this->ask($this->staffA2);

        foreach ([route('legal.matters.index'), route('legal.matters.show', $matter), route('legal.agreements.index'), route('legal.reports', ['report' => 'matters']), route('legal.advice.show', $request)] as $url) {
            $this->actingAs($this->internalAuditor)->get($url)->assertForbidden();
        }
        $this->actingAs($this->staffA)->get(route('legal.matters.show', $matter))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('legal.advice.show', $request))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('legal.matters.store'), $this->matterPayload())->assertForbidden();

        // The head of the department concerned sees the matter and the requests from the department
        $this->actingAs($this->dirA)->get(route('legal.matters.show', $matter))->assertOk()->assertDontSee('Record judgment');
        $this->get(route('legal.advice.show', $request))->assertOk();
        $this->get(route('legal.reports', ['report' => 'advice']))->assertOk();
        $this->get(route('legal.reports', ['report' => 'matters']))->assertForbidden();

        // The supervising ED sees all of Legal; the officer only the matters (not a manager's steps)
        $this->actingAs($this->ed)->get(route('legal.matters.index'))->assertOk()->assertSee('KTIRS v. Sample Mills Ltd');
        $this->actingAs($this->officer)->post(route('legal.matters.assign', $matter), ['counsel_id' => $this->dirB->id])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('legal.matters.assign', $matter), ['counsel_id' => $this->staffA->id])->assertSessionHasErrors('counsel_id');
    }

    public function test_advice_is_assigned_discussed_and_answered_on_time(): void
    {
        Notification::fake();
        $urgent = $this->ask($this->staffA2, ['subject' => 'Urgent wording', 'urgent' => 1]);
        $this->assertStringStartsWith('KTIRS/DIRB/ADV/2026/', $urgent->number);
        $this->assertSame('2026-12-09', $urgent->due_on->toDateString());
        $request = $this->ask($this->staffA2);
        $this->assertSame('2026-12-21', $request->due_on->toDateString());
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => str_contains($n->headline, '(urgent)'));

        $this->actingAs($this->officer)->post(route('legal.advice.assign', $request), ['assigned_to' => $this->dirB->id])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('legal.advice.assign', $request), ['assigned_to' => $this->officer->id])->assertSessionHasNoErrors();
        $this->assertSame(AdviceStatus::InProgress, $request->fresh()->status);
        Notification::assertSentTo($this->officer, OfficeNotice::class);

        // Internal notes stay inside Legal
        $this->actingAs($this->officer)->post(route('legal.advice.comment', $request), ['body' => 'Check the residence rules first.', 'internal' => 1])->assertSessionHasNoErrors();
        $this->post(route('legal.advice.comment', $request), ['body' => 'Please send the employment letters.'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA2)->get(route('legal.advice.show', $request))->assertOk()
            ->assertSee('Please send the employment letters.')->assertDontSee('Check the residence rules first.');
        $this->actingAs($this->staffA2)->post(route('legal.advice.answer', $request), ['advice' => 'Yes.'])->assertForbidden();
        $this->actingAs($this->staffA2)->get(route('legal.advice.pdf', $request))->assertForbidden();

        $this->travelTo('2026-12-10 10:00');
        $this->assertTrue($urgent->fresh()->isOverdue());
        $this->actingAs($this->officer)->post(route('legal.advice.answer', $request), ['advice' => 'You may assess the local company as the employer.'])->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame(AdviceStatus::Answered, $request->status);
        $this->assertTrue($request->answeredOnTime());
        Notification::assertSentTo($this->staffA2, OfficeNotice::class, fn ($n) => str_contains($n->headline, 'Legal advice given'));
        $this->actingAs($this->staffA2)->get(route('legal.advice.pdf', $request))->assertOk()->assertHeader('content-type', 'application/pdf');

        // A follow-up question reopens it; the requester may withdraw an open one
        $this->post(route('legal.advice.reopen', $request), ['question' => 'Does that cover expatriates?'])->assertSessionHasNoErrors();
        $this->assertTrue($request->fresh()->status->isOpen());
        $this->post(route('legal.advice.withdraw', $urgent), ['reason' => 'No longer needed.'])->assertSessionHasNoErrors();
        $this->assertSame(AdviceStatus::Withdrawn, $urgent->fresh()->status);
        $this->actingAs($this->staffA2)->get(route('legal.advice.index'))->assertOk()->assertSee('Urgent wording');
    }

    public function test_the_agreements_register_and_its_notices(): void
    {
        $this->actingAs($this->staffA)->get(route('legal.agreements.create'))->assertForbidden();
        $this->actingAs($this->officer)->post(route('legal.agreements.store'), [
            'title' => 'Cleaning', 'kind' => 'services', 'counterparty' => 'Sweep Ltd', 'starts_on' => '2026-01-01', 'ends_on' => '2025-12-31',
        ])->assertSessionHasErrors('ends_on');
        $this->post(route('legal.agreements.store'), [
            'title' => 'Cleaning of headquarters', 'kind' => 'services', 'counterparty' => 'Sweep Ltd', 'directorate_id' => $this->a->id, 'value' => 4_800_000,
            'signed_on' => '2026-01-01', 'starts_on' => '2026-01-01', 'ends_on' => '2027-02-05',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $agreement = LegalAgreement::latest('id')->first();
        $this->assertStringStartsWith('KTIRS/DIRB/AGR/2026/', $agreement->number);
        $this->assertSame('expiring', $agreement->state());

        // The head of the department responsible sees it, and is told as the end comes near
        $this->actingAs($this->dirA)->get(route('legal.agreements.show', $agreement))->assertOk()->assertSee('Sweep Ltd');
        $this->actingAs($this->staffA)->get(route('legal.agreements.show', $agreement))->assertForbidden();
        Notification::fake();
        $this->artisan('legal:reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Cleaning of headquarters'));
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'Cleaning of headquarters'));

        $this->actingAs($this->officer)->post(route('legal.agreements.renew', $agreement), ['ends_on' => '2027-01-01', 'note' => 'Extended.'])->assertSessionHasErrors('ends_on');
        $this->post(route('legal.agreements.renew', $agreement), ['ends_on' => '2028-02-05', 'note' => 'Renewed for a year.'])->assertSessionHasNoErrors();
        $this->assertSame('2028-02-05', $agreement->fresh()->ends_on->toDateString());
        $this->assertSame('2027-02-05', $agreement->events()->where('action', 'renewed')->first()->previous_end->toDateString());

        $this->post(route('legal.agreements.terminate', $agreement), ['terminated_on' => '2026-12-01', 'reason' => 'Poor work.'])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('legal.agreements.terminate', $agreement), ['terminated_on' => '2026-12-08', 'reason' => 'Poor work.'])->assertSessionHasErrors('terminated_on');
        $this->post(route('legal.agreements.terminate', $agreement), ['terminated_on' => '2026-12-01', 'reason' => 'Poor work.'])->assertSessionHasNoErrors();
        $this->assertTrue($agreement->fresh()->isTerminated());
        $this->post(route('legal.agreements.renew', $agreement), ['ends_on' => '2029-01-01', 'note' => 'Again.'])->assertSessionHasErrors('ends_on');
        $this->get(route('legal.agreements.index', ['status' => 'terminated']))->assertOk()->assertSee('Cleaning of headquarters');
    }

    public function test_reminders_tell_counsel_and_managers_once_each(): void
    {
        $matter = $this->openMatter($this->officer, ['filed_on' => '2026-11-02', 'suit_number' => 'KTH/2', 'first_hearing_on' => '2026-12-10']);
        $late = $this->openMatter($this->officer, ['title' => 'Unrecorded v. KTIRS', 'filed_on' => '2026-11-02', 'suit_number' => 'KTH/3', 'first_hearing_on' => '2026-12-07']);
        $this->ask($this->staffA2);
        $overdue = $this->ask($this->staffA2, ['subject' => 'Old question']);
        $overdue->forceFill(['due_on' => '2026-12-01', 'assigned_to' => $this->officer->id, 'status' => AdviceStatus::InProgress])->save();
        $this->travelTo('2026-12-08 08:30');

        Notification::fake();
        $this->artisan('legal:reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->officer, OfficeNotice::class, 1);
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => ! str_contains($n->detail, 'In court')
            && str_contains($n->detail, 'past sittings: '.$late->number) && str_contains($n->detail, $overdue->number));
        Notification::assertSentTo($this->dirB, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'not yet assigned') && str_contains($n->detail, $overdue->number));
        Notification::assertNotSentTo($this->staffA2, OfficeNotice::class);

        $this->travelTo('2026-12-09 08:30');
        Notification::fake();
        $this->artisan('legal:reminders')->assertSuccessful();
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_contains($n->detail, 'In court: Thu 10 Dec: '.$matter->title));

        $this->travelTo('2026-12-12 08:30'); // Saturday
        Notification::fake();
        $this->artisan('legal:reminders')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_reports_open_and_export(): void
    {
        $matter = $this->openMatter($this->officer, ['filed_on' => '2026-11-02', 'suit_number' => 'KTH/2', 'first_hearing_on' => '2026-12-10']);
        $this->ask($this->staffA2);
        $this->actingAs($this->dirB);
        foreach (['diary', 'matters', 'recovery', 'advice', 'agreements'] as $report) {
            $this->get(route('legal.reports', ['report' => $report]))->assertOk();
        }
        $this->get(route('legal.reports', ['report' => 'diary']))->assertSee($matter->title);
        $csv = $this->get(route('legal.reports', ['report' => 'matters', 'export' => 'csv']))->assertOk();
        $this->assertStringContainsString(LegalMatterKind::TaxRecovery->short(), $csv->streamedContent());
        $this->get(route('legal.reports', ['report' => 'diary', 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('legal.reports', 'nope'))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertSee('Legal');
    }
}
