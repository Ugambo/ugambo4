<?php

namespace Tests\Feature\Hr;

use App\Enums\AppraisalStatus;
use App\Enums\HistoryKind;
use App\Enums\PromotionCandidateStatus;
use App\Enums\PromotionExerciseStatus;
use App\Enums\Rank;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Directorate;
use App\Models\DisciplinaryCase;
use App\Models\PromotionCandidate;
use App\Models\PromotionExercise;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * HR lists the officers due by years on grade, checks appraisal scores, discipline and the examination, and
 * recommends; the EC approves; HR puts the promotions on the records and issues the letters.
 * Staff A (GL 8 since 2022, two good appraisals) is due and meets every condition; Staff A2 (GL 10 since mid-2023)
 * is due but has no appraisals and an open case; Staff B (GL 5 since 2025) is not yet due.
 */
class PromotionTest extends DocumentTestCase
{
    /** @var array<int, StaffRecord> user id => record */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00');
        config(['eoffice.hr_department' => 'HCMD']);
        $hcmd = Directorate::factory()->create(['name' => 'Human Capital Management', 'abbreviation' => 'HCMD', 'supervising_ed_id' => $this->ed->id]);
        $hcmd->update(['head_user_id' => $this->userOfRank(Rank::Director, ['name' => 'Director HCM', 'directorate_id' => $hcmd->id])->id]);
        foreach ([[$this->staffA, 8, '2022-01-01'], [$this->staffA2, 10, '2023-06-01'], [$this->staffB, 5, '2025-06-01'], [$this->hodA, 12, '2025-01-01']] as [$u, $gl, $since]) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'file_number' => 'KT'.$u->id, 'surname' => explode(' ', $u->name)[1] ?? 'Officer', 'first_name' => explode(' ', $u->name)[0],
                'rank' => $u->rank, 'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active',
                'grade_level' => $gl, 'step' => 4, 'designation' => 'Tax Officer', 'date_of_first_appointment' => '2015-01-01', 'date_of_present_appointment' => $since,
            ]);
        }
        foreach ([2025 => 3.5, 2026 => 3.0] as $year => $score) {
            $cycle = AppraisalCycle::create(['year' => $year, 'status' => 'closed', 'self_due_on' => $year.'-11-30', 'review_due_on' => $year.'-12-15', 'created_by' => $this->hr->id]);
            Appraisal::forceCreate(['appraisal_cycle_id' => $cycle->id, 'staff_record_id' => $this->records[$this->staffA->id]->id, 'user_id' => $this->staffA->id,
                'status' => AppraisalStatus::Completed->value, 'score' => $score, 'rating' => 'good']);
        }
        DisciplinaryCase::forceCreate(['number' => 'KTIRS/HCMD/DSC/2026/0001', 'staff_record_id' => $this->records[$this->staffA2->id]->id, 'user_id' => $this->staffA2->id,
            'category' => 'lateness', 'subject' => 'Lateness', 'allegation' => 'Late on several days', 'status' => 'query', 'issued_by' => $this->hr->id, 'reply_due_on' => '2026-12-10']);
        Notification::fake();
    }

    private function exercise(): PromotionExercise
    {
        $this->actingAs($this->hr)->post(route('hr.promotions.store'), ['year' => 2027, 'effective_on' => '2027-01-01'])->assertSessionHasNoErrors();
        $exercise = PromotionExercise::where('year', 2027)->firstOrFail();
        $this->actingAs($this->hr)->post(route('hr.promotions.find', $exercise))->assertSessionHasNoErrors();

        return $exercise;
    }

    private function candidate(User $u): PromotionCandidate
    {
        return PromotionCandidate::where('user_id', $u->id)->firstOrFail();
    }

    public function test_hr_lists_the_officers_due_and_what_each_one_lacks(): void
    {
        $this->actingAs($this->staffA)->get(route('hr.promotions.index'))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('hr.promotions.store'), ['year' => 2027, 'effective_on' => '2027-01-01'])->assertForbidden();
        $exercise = $this->exercise();
        $this->assertEqualsCanonicalizing([$this->staffA->id, $this->staffA2->id], $exercise->candidates()->pluck('user_id')->all());

        $a = $this->candidate($this->staffA);
        $this->assertTrue($a->eligible);
        $this->assertSame(9, $a->to_grade);
        $this->assertEqualsWithDelta(3.25, (float) $a->appraisal_score, 0.001);
        $a2 = $this->candidate($this->staffA2);
        $this->assertFalse($a2->eligible);
        $this->assertSame(12, $a2->to_grade); // GL 11 is not used
        $this->assertStringContainsString('No completed appraisal', implode(' ', $a2->shortfalls));
        $this->assertStringContainsString('disciplinary case is open', implode(' ', $a2->shortfalls));

        // HR can add an officer not yet due; they show what they lack
        $this->actingAs($this->hr)->post(route('hr.promotions.add', $exercise), ['staff_record_id' => $this->records[$this->staffB->id]->id])->assertSessionHasNoErrors();
        $b = $this->candidate($this->staffB);
        $this->assertStringContainsString('2 needed', implode(' ', $b->shortfalls));
        $this->actingAs($this->hr)->delete(route('hr.promotions.candidates.remove', $b))->assertSessionHasNoErrors();
        $this->assertNull(PromotionCandidate::where('user_id', $this->staffB->id)->first());

        $this->actingAs($this->hr)->get(route('hr.promotions.index'))->assertOk();
        $this->actingAs($this->hr)->get(route('hr.promotions.show', $exercise))->assertOk()->assertSee('Staff A');
        $this->actingAs($this->hr)->get(route('hr.promotions.show', [$exercise, 'show' => 'not_eligible']))->assertOk();
        $this->actingAs($this->hr)->get(route('hr.promotions.candidates.show', $a2))->assertOk()->assertSee('disciplinary case is open');
    }

    public function test_recommended_officers_are_approved_by_the_ec_and_put_on_the_records(): void
    {
        $exercise = $this->exercise();
        $a = $this->candidate($this->staffA);
        $a2 = $this->candidate($this->staffA2);

        $this->actingAs($this->hr)->post(route('hr.promotions.submit', $exercise))->assertSessionHasErrors('exercise');
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a), ['action' => 'recommend', 'to_grade' => 9, 'exam_score' => 55])->assertSessionHasErrors('exam_score');
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a), ['action' => 'recommend', 'to_grade' => 8, 'exam_score' => 75])->assertSessionHasErrors('to_grade');
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a), ['action' => 'recommend', 'to_grade' => 9, 'exam_score' => 75, 'to_designation' => 'Senior Tax Officer'])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a2), ['action' => 'recommend', 'to_grade' => 12, 'exam_score' => 80])->assertSessionHasErrors('hr_note');
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a2), ['action' => 'not_recommend', 'to_grade' => 12])->assertSessionHasErrors('hr_note');
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a2), ['action' => 'not_recommend', 'to_grade' => 12, 'hr_note' => 'Case still open'])->assertSessionHasNoErrors();

        $this->actingAs($this->hr)->post(route('hr.promotions.submit', $exercise))->assertSessionHasNoErrors();
        $this->assertSame(PromotionExerciseStatus::Submitted, $exercise->refresh()->status);
        $this->actingAs($this->hr)->post(route('hr.promotions.decide', $exercise), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->ec)->get(route('hr.promotions.show', $exercise))->assertOk();
        $this->actingAs($this->ec)->post(route('hr.promotions.decide', $exercise), ['action' => 'return'])->assertSessionHasErrors('note');
        $this->actingAs($this->ec)->post(route('hr.promotions.decide', $exercise), ['action' => 'return', 'note' => 'Confirm the exam scores'])->assertSessionHasNoErrors();
        $this->assertSame(PromotionExerciseStatus::Draft, $exercise->refresh()->status);
        $this->actingAs($this->hr)->post(route('hr.promotions.submit', $exercise))->assertSessionHasNoErrors();
        $this->actingAs($this->ec)->post(route('hr.promotions.decide', $exercise), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(PromotionCandidateStatus::Approved, $a->refresh()->status);
        $this->assertSame(PromotionCandidateStatus::NotRecommended, $a2->refresh()->status);

        $this->actingAs($this->ec)->post(route('hr.promotions.implement', $exercise))->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr.promotions.implement', $exercise))->assertSessionHasNoErrors();
        $this->assertSame(PromotionExerciseStatus::Implemented, $exercise->refresh()->status);
        $a->refresh();
        $this->assertSame(PromotionCandidateStatus::Promoted, $a->status);
        $this->assertStringStartsWith('KTIRS/HCMD/PRM/', $a->letter_number);
        $record = $this->records[$this->staffA->id]->refresh();
        $this->assertSame([9, 1, 'Senior Tax Officer', '2027-01-01'], [(int) $record->grade_level, (int) $record->step, $record->designation, $record->date_of_present_appointment->toDateString()]);
        $this->assertSame(HistoryKind::Promotion, $record->history()->latest('id')->first()->kind);
        $this->assertSame(10, (int) $this->records[$this->staffA2->id]->refresh()->grade_level);

        $this->actingAs($this->staffA)->get(route('hr.promotions.letter', $a))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->staffB)->get(route('hr.promotions.letter', $a))->assertForbidden();
        $this->actingAs($this->hr)->get(route('hr.career-reports', ['report' => 'promotions', 'year' => 2027]))->assertOk()->assertSee('Staff A');
    }

    public function test_the_ec_can_strike_out_an_officer(): void
    {
        $exercise = $this->exercise();
        $a = $this->candidate($this->staffA);
        $a2 = $this->candidate($this->staffA2);
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a), ['action' => 'recommend', 'to_grade' => 9, 'exam_score' => 75])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a2), ['action' => 'recommend', 'to_grade' => 12, 'exam_score' => 70, 'hr_note' => 'Case is minor; exemplary otherwise'])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('hr.promotions.submit', $exercise))->assertSessionHasNoErrors();
        // Once sent, the list cannot change
        $this->actingAs($this->hr)->post(route('hr.promotions.candidates.recommend', $a2), ['action' => 'listed', 'to_grade' => 12])->assertSessionHasErrors('exercise');
        $this->actingAs($this->ec)->post(route('hr.promotions.decide', $exercise), ['action' => 'approve', 'not_approved' => [$a2->id], 'notes' => [$a2->id => 'After the case is closed']])->assertSessionHasNoErrors();
        $this->assertSame(PromotionCandidateStatus::NotApproved, $a2->refresh()->status);
        $this->assertSame('After the case is closed', $a2->decision_note);
        $this->actingAs($this->hr)->post(route('hr.promotions.implement', $exercise))->assertSessionHasNoErrors();
        $this->assertSame(10, (int) $this->records[$this->staffA2->id]->refresh()->grade_level);
        $this->assertSame(9, (int) $this->records[$this->staffA->id]->refresh()->grade_level);
    }
}
