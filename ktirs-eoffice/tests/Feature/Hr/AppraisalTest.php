<?php

namespace Tests\Feature\Hr;

use App\Enums\AppraisalRating;
use App\Enums\AppraisalStatus;
use App\Enums\Rank;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Directorate;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * The yearly appraisal: HR opens the year, the officer fills in a self-assessment, the reporting officer scores it,
 * the countersigning officer agrees or differs, and the officer signs it as seen. Staff A is in HOD A's unit under
 * Director A, so HOD A reports and Director A countersigns.
 */
class AppraisalTest extends DocumentTestCase
{
    private User $hcmHead;

    /** @var array<int, StaffRecord> user id => record */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.hr_department' => 'HCMD']);
        $hcmd = Directorate::factory()->create(['name' => 'Human Capital Management', 'abbreviation' => 'HCMD', 'supervising_ed_id' => $this->ed->id]);
        $this->hcmHead = $this->userOfRank(Rank::Director, ['name' => 'Director HCM', 'directorate_id' => $hcmd->id]);
        $hcmd->update(['head_user_id' => $this->hcmHead->id]);
        foreach ([$this->staffA, $this->staffA2, $this->staffB, $this->hodA, $this->dirA, $this->ed, $this->ec] as $u) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'file_number' => 'KT'.$u->id, 'surname' => explode(' ', $u->name)[1] ?? 'Officer', 'first_name' => explode(' ', $u->name)[0],
                'rank' => $u->rank, 'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active', 'grade_level' => 8,
            ]);
        }
        Notification::fake();
    }

    private function openYear(): AppraisalCycle
    {
        $this->actingAs($this->hr)->post(route('hr.appraisals.cycles.store'), ['year' => 2026, 'self_due_on' => '2026-12-18', 'review_due_on' => '2027-01-15'])->assertSessionHasNoErrors();
        $cycle = AppraisalCycle::where('year', 2026)->firstOrFail();
        $this->actingAs($this->hr)->post(route('hr.appraisals.cycles.open', $cycle))->assertSessionHasNoErrors();

        return $cycle->refresh();
    }

    private function formOf(User $u): Appraisal
    {
        return Appraisal::where('user_id', $u->id)->firstOrFail();
    }

    /** @return array<string, int> */
    private function scores(int $each): array
    {
        return array_fill_keys(array_keys(config('eoffice.appraisal_factors')), $each);
    }

    private function selfAssess(User $u): void
    {
        $this->actingAs($u)->post(route('hr.appraisals.self', $this->formOf($u)), [
            'duties' => 'Assessment of returns', 'achievements' => 'Cleared the backlog', 'action' => 'submit',
        ])->assertSessionHasNoErrors();
    }

    public function test_opening_the_year_gives_every_officer_a_form_with_the_right_officers(): void
    {
        $this->actingAs($this->staffA)->post(route('hr.appraisals.cycles.store'), ['year' => 2026, 'self_due_on' => '2026-12-18', 'review_due_on' => '2027-01-15'])->assertForbidden();
        $cycle = $this->openYear();
        $this->assertTrue($cycle->isOpen());
        // Everyone with a record except the EC
        $this->assertSame(6, $cycle->appraisals()->count());
        $this->assertNull(Appraisal::where('user_id', $this->ec->id)->first());

        $a = $this->formOf($this->staffA);
        $this->assertSame(AppraisalStatus::SelfAssessment, $a->status);
        $this->assertSame([$this->hodA->id, $this->dirA->id], [$a->reporting_officer_id, $a->countersigning_officer_id]);
        $hod = $this->formOf($this->hodA);
        $this->assertSame([$this->dirA->id, $this->ed->id], [$hod->reporting_officer_id, $hod->countersigning_officer_id]);
        $dir = $this->formOf($this->dirA);
        $this->assertSame([$this->ed->id, $this->ec->id], [$dir->reporting_officer_id, $dir->countersigning_officer_id]);
        $ed = $this->formOf($this->ed);
        $this->assertSame([$this->ec->id, null], [$ed->reporting_officer_id, $ed->countersigning_officer_id]);

        $this->actingAs($this->staffA)->get(route('hr.appraisals.index'))->assertOk()->assertSee('self-assessment', false);
        $this->actingAs($this->hr)->get(route('hr.appraisals.index'))->assertOk();
        $this->actingAs($this->hr)->get(route('hr.appraisals.index', ['status' => 'late']))->assertOk();
        $this->actingAs($this->hr)->get(route('hr.appraisals.index', ['status' => 'missing']))->assertOk();
        $this->actingAs($this->dirA)->get(route('hr.appraisals.index'))->assertOk();
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertOk()->assertSee('Fill in your self-assessment');
    }

    public function test_the_form_goes_from_officer_to_reporting_and_countersigning_officers_and_back(): void
    {
        $this->openYear();
        $a = $this->formOf($this->staffA);
        // Not yet sent: the reporting officer cannot score it; others cannot see it
        $this->actingAs($this->hodA)->post(route('hr.appraisals.report', $a), ['scores' => $this->scores(4), 'reporting_comments' => 'Good', 'promotability' => 'ready'])->assertForbidden();
        $this->actingAs($this->staffB)->get(route('hr.appraisals.show', $a))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('hr.appraisals.self', $a), ['action' => 'submit'])->assertSessionHasErrors('achievements');
        $this->selfAssess($this->staffA);
        $this->assertSame(AppraisalStatus::Reporting, $a->refresh()->status);

        $this->actingAs($this->hodA)->get(route('hr.appraisals.show', $a))->assertOk()->assertSee('Cleared the backlog');
        $this->actingAs($this->hodA)->post(route('hr.appraisals.report', $a), ['scores' => ['knowledge' => 4], 'reporting_comments' => 'Good', 'promotability' => 'ready'])->assertSessionHasErrors();
        $this->actingAs($this->hodA)->post(route('hr.appraisals.report', $a), [
            'scores' => ['initiative' => 5, 'leadership' => 3] + $this->scores(4), 'reporting_comments' => 'Reliable and careful', 'promotability' => 'ready',
        ])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame(AppraisalStatus::Countersigning, $a->status);
        $this->assertEqualsWithDelta(4.0, $a->averageScore(), 0.001);
        // The officer does not see the scores until the countersigning officer is done
        $this->actingAs($this->staffA)->get(route('hr.appraisals.show', $a))->assertOk()->assertDontSee('Reliable and careful');

        $this->actingAs($this->dirA)->post(route('hr.appraisals.countersign', $a), ['agrees' => 0])->assertSessionHasErrors('countersign_score');
        $this->actingAs($this->dirA)->post(route('hr.appraisals.countersign', $a), ['agrees' => 0, 'countersign_score' => 4.6, 'countersign_comments' => 'Better than scored'])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame(AppraisalStatus::Acknowledging, $a->status);
        $this->assertEqualsWithDelta(4.6, (float) $a->score, 0.001);
        $this->assertSame(AppraisalRating::Outstanding, $a->rating);
        $this->assertSame('2026-12-14', $a->acknowledge_due_on->toDateString());

        $this->actingAs($this->staffA)->get(route('hr.appraisals.show', $a))->assertOk()->assertSee('Reliable and careful');
        $this->actingAs($this->staffA)->post(route('hr.appraisals.acknowledge', $a), ['agrees' => 1])->assertSessionHasNoErrors();
        $this->assertSame(AppraisalStatus::Completed, $a->refresh()->status);
        $this->actingAs($this->staffA)->get(route('hr.appraisals.pdf', $a))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->hr)->get(route('hr.staff.show', $this->records[$this->staffA->id]))->assertOk()->assertSee('Outstanding');
    }

    public function test_a_disagreement_goes_to_hr_and_unsigned_forms_count_as_seen(): void
    {
        $this->openYear();
        foreach ([$this->staffA, $this->staffA2] as $u) {
            $this->selfAssess($u);
            $a = $this->formOf($u);
            $this->actingAs(User::find($a->reporting_officer_id))->post(route('hr.appraisals.report', $a), ['scores' => $this->scores(2), 'reporting_comments' => 'Late often', 'promotability' => 'not_yet'])->assertSessionHasNoErrors();
            $this->actingAs(User::find($a->countersigning_officer_id))->post(route('hr.appraisals.countersign', $a), ['agrees' => 1])->assertSessionHasNoErrors();
        }
        $a = $this->formOf($this->staffA);
        $this->assertSame(AppraisalRating::Fair, $a->refresh()->rating);
        $this->actingAs($this->staffA)->post(route('hr.appraisals.acknowledge', $a), ['agrees' => 0])->assertSessionHasErrors('officer_comments');
        $this->actingAs($this->staffA)->post(route('hr.appraisals.acknowledge', $a), ['agrees' => 0, 'officer_comments' => 'I was on approved leave'])->assertSessionHasNoErrors();
        $this->assertSame(AppraisalStatus::Disputed, $a->refresh()->status);
        $this->actingAs($this->staffA)->post(route('hr.appraisals.settle', $a), ['note' => 'Mine'])->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr.appraisals.settle', $a), ['note' => 'Leave confirmed; score raised', 'score' => 3])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame(AppraisalStatus::Completed, $a->status);
        $this->assertSame(AppraisalRating::Good, $a->rating);

        // Staff A2 does not sign within five working days
        $this->travelTo('2026-12-15 09:00');
        $this->artisan('hr:career-reminders')->assertSuccessful();
        $this->assertSame(AppraisalStatus::Completed, $this->formOf($this->staffA2)->status);
    }

    public function test_hr_can_send_back_change_officers_cancel_and_close_the_year(): void
    {
        $cycle = $this->openYear();
        $a = $this->formOf($this->staffA);
        $this->selfAssess($this->staffA);
        $this->actingAs($this->hodA)->post(route('hr.appraisals.return', $a), ['note' => 'Add your training'])->assertSessionHasNoErrors();
        $this->assertSame(AppraisalStatus::SelfAssessment, $a->refresh()->status);

        $this->actingAs($this->hr)->post(route('hr.appraisals.reassign', $a), ['reporting_officer_id' => $this->staffA2->id])->assertSessionHasErrors('reporting_officer_id');
        $this->actingAs($this->hr)->post(route('hr.appraisals.reassign', $a), ['reporting_officer_id' => $this->dirA->id, 'countersigning_officer_id' => $this->ed->id])->assertSessionHasNoErrors();
        $this->assertSame($this->dirA->id, $a->refresh()->reporting_officer_id);

        $b = $this->formOf($this->staffA2);
        $this->actingAs($this->hr)->post(route('hr.appraisals.cancel', $b), ['note' => 'Study leave all year'])->assertSessionHasNoErrors();
        $this->assertSame(AppraisalStatus::Cancelled, $b->refresh()->status);

        // A new officer joins and is added
        $new = $this->userOfRank(Rank::Staff, ['name' => 'New Officer', 'directorate_id' => $this->staffA->directorate_id, 'department_id' => $this->staffA->department_id]);
        StaffRecord::factory()->create(['user_id' => $new->id, 'file_number' => 'KTNEW', 'rank' => Rank::Staff, 'directorate_id' => $new->directorate_id, 'department_id' => $new->department_id, 'status' => 'active']);
        $this->actingAs($this->hr)->post(route('hr.appraisals.cycles.add-missing', $cycle))->assertSessionHasNoErrors();
        $this->assertNotNull(Appraisal::where('user_id', $new->id)->first());

        $this->actingAs($this->hr)->post(route('hr.appraisals.cycles.close', $cycle))->assertSessionHasNoErrors();
        $this->assertSame(AppraisalStatus::Lapsed, $a->refresh()->status);
        $this->assertSame(AppraisalStatus::Cancelled, $b->refresh()->status);
        $this->actingAs($this->hr)->get(route('hr.career-reports', ['report' => 'appraisal']))->assertOk();
        $this->actingAs($this->hr)->get(route('hr.career-reports', ['report' => 'ratings']))->assertOk();
        $this->actingAs($this->staffA)->get(route('hr.career-reports', ['report' => 'appraisal']))->assertForbidden();
    }
}
