<?php

namespace Tests\Feature\Hr;

use App\Enums\HistoryKind;
use App\Enums\NominationStatus;
use App\Enums\Rank;
use App\Enums\TrainingPlanStatus;
use App\Enums\TrainingProgrammeStatus;
use App\Models\Directorate;
use App\Models\StaffHistory;
use App\Models\StaffRecord;
use App\Models\TrainingNomination;
use App\Models\TrainingPlan;
use App\Models\TrainingProgramme;
use App\Models\User;
use App\Notifications\OfficeNotice;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * HR (the HR officer, and the Director of Human Capital Management) runs the training plan; the EC approves
 * it. Staff A is in HOD A's Assessment unit; Staff A2 has no unit, so Director A recommends for them.
 */
class TrainingTest extends DocumentTestCase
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
        foreach ([$this->staffA, $this->staffA2, $this->staffB, $this->hodA, $this->dirA] as $u) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'file_number' => 'KT'.$u->id, 'surname' => explode(' ', $u->name)[1] ?? 'Officer', 'first_name' => explode(' ', $u->name)[0],
                'rank' => $u->rank, 'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active',
            ]);
        }
        Notification::fake();
    }

    /** An approved plan for 2026 with one open programme. */
    private function openProgramme(array $extra = []): TrainingProgramme
    {
        $this->actingAs($this->hr)->post(route('hr.training.plans.store'), ['year' => 2026])->assertSessionHasNoErrors();
        $plan = TrainingPlan::where('year', 2026)->firstOrFail();
        $this->actingAs($this->hr)->post(route('hr.training.programmes.store'), $extra + [
            'training_plan_id' => $plan->id, 'title' => 'Records management', 'kind' => 'in_house', 'venue' => 'Training Room',
            'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15', 'places' => 2, 'cost_per_head' => 5000,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('hr.training.plans.submit', $plan))->assertSessionHasNoErrors();
        $this->actingAs($this->ec)->post(route('hr.training.plans.decide', $plan), ['action' => 'approve'])->assertSessionHasNoErrors();

        return TrainingProgramme::latest('id')->firstOrFail();
    }

    public function test_the_plan_is_drawn_up_by_hr_and_approved_by_the_ec(): void
    {
        $this->actingAs($this->staffA)->post(route('hr.training.plans.store'), ['year' => 2027])->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr.training.plans.store'), ['year' => 2027])->assertSessionHasNoErrors();
        $plan = TrainingPlan::where('year', 2027)->firstOrFail();
        $this->actingAs($this->hr)->post(route('hr.training.plans.submit', $plan))->assertSessionHasErrors('plan');

        $this->actingAs($this->hr)->post(route('hr.training.programmes.store'), [
            'training_plan_id' => $plan->id, 'title' => 'Induction', 'kind' => 'in_house', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-21',
        ])->assertSessionHasErrors('starts_on');
        $this->actingAs($this->hr)->post(route('hr.training.programmes.store'), [
            'training_plan_id' => $plan->id, 'title' => 'Induction', 'kind' => 'in_house', 'starts_on' => '2027-03-09', 'ends_on' => '2027-03-13', 'places' => 30,
        ])->assertSessionHasNoErrors();
        $programme = TrainingProgramme::firstOrFail();
        $this->assertSame(TrainingProgrammeStatus::Planned, $programme->status);
        // Planned programmes are HR's working papers until approved
        $this->actingAs($this->staffA)->get(route('hr.training.programmes.show', $programme))->assertNotFound();

        $this->actingAs($this->hr)->post(route('hr.training.plans.submit', $plan))->assertSessionHasNoErrors();
        $this->assertSame(TrainingPlanStatus::Submitted, $plan->fresh()->status);
        Notification::assertSentTo($this->ec, OfficeNotice::class);
        $this->actingAs($this->hr)->put(route('hr.training.programmes.update', $programme), [
            'title' => 'Changed', 'kind' => 'in_house', 'starts_on' => '2027-03-09', 'ends_on' => '2027-03-13',
        ])->assertSessionHasErrors('title');

        $this->actingAs($this->hcmHead)->post(route('hr.training.plans.decide', $plan), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('hr.training.plans.decide', $plan), ['action' => 'return'])->assertSessionHasErrors('note');
        $this->actingAs($this->ec)->post(route('hr.training.plans.decide', $plan), ['action' => 'return', 'note' => 'Add a course for drivers.'])->assertSessionHasNoErrors();
        $this->assertSame(TrainingPlanStatus::Draft, $plan->fresh()->status);
        $this->actingAs($this->hr)->get(route('hr.training.index', ['year' => 2027]))->assertOk()->assertSee('Add a course for drivers.');

        $this->actingAs($this->hr)->post(route('hr.training.plans.submit', $plan));
        $this->actingAs($this->ec)->post(route('hr.training.plans.decide', $plan), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(TrainingProgrammeStatus::Open, $programme->fresh()->status);
        Notification::assertSentTo($this->dirA, OfficeNotice::class);
        $this->actingAs($this->staffA)->get(route('hr.training.programmes.show', $programme))->assertOk()->assertSee('Ask to attend');
    }

    public function test_request_recommend_approve_attend_and_report_back(): void
    {
        $p = $this->openProgramme();

        $this->actingAs($this->staffA)->post(route('hr.training.programmes.ask', $p), ['reason' => 'I keep the unit\'s files.'])->assertSessionHasNoErrors();
        $n = TrainingNomination::where('user_id', $this->staffA->id)->firstOrFail();
        $this->assertSame(NominationStatus::Requested, $n->status);
        $this->assertSame($this->hodA->id, $n->recommender_id); // the head of their unit
        $this->actingAs($this->dirB)->post(route('hr.training.nominations.recommend', $n), ['action' => 'recommend'])->assertForbidden();
        $this->actingAs($this->hodA)->post(route('hr.training.nominations.recommend', $n), ['action' => 'recommend'])->assertSessionHasNoErrors();
        $this->assertSame(NominationStatus::Nominated, $n->fresh()->status);
        $this->actingAs($this->hr)->post(route('hr.training.nominations.decide', $n), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(NominationStatus::Approved, $n->fresh()->status);

        // Staff A2 has no unit: Director A recommends. HR fills the last place; then no more fit.
        $this->actingAs($this->staffA2)->post(route('hr.training.programmes.ask', $p))->assertSessionHasNoErrors();
        $this->assertSame($this->dirA->id, TrainingNomination::where('user_id', $this->staffA2->id)->value('recommender_id'));
        $this->actingAs($this->hr)->post(route('hr.training.programmes.nominate', $p), ['staff_record_id' => $this->records[$this->staffB->id]->id])->assertSessionHasNoErrors();
        $a2 = TrainingNomination::where('user_id', $this->staffA2->id)->firstOrFail();
        $this->actingAs($this->hr)->post(route('hr.training.nominations.decide', $a2), ['action' => 'approve'])->assertSessionHasErrors('reason');
        $this->actingAs($this->hr)->post(route('hr.training.nominations.decide', $a2), ['action' => 'decline'])->assertSessionHasErrors('note');
        $this->actingAs($this->hr)->post(route('hr.training.nominations.decide', $a2), ['action' => 'decline', 'note' => 'The programme is full.'])->assertSessionHasNoErrors();

        // Attendance once it has started; the report back within 10 working days of the end
        $this->actingAs($this->hr)->post(route('hr.training.programmes.attendance', $p), ['marks' => [$n->id => 'attended']])->assertSessionHasErrors('marks');
        $this->travelTo('2026-12-15 16:00');
        $b = TrainingNomination::where('user_id', $this->staffB->id)->firstOrFail();
        $this->actingAs($this->staffA)->post(route('hr.training.nominations.withdraw', $n))->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr.training.programmes.attendance', $p), ['marks' => [$n->id => 'attended', $b->id => 'absent']])->assertSessionHasNoErrors();
        $n->refresh();
        $this->assertSame(NominationStatus::Attended, $n->status);
        $this->assertSame('2026-12-29', $n->report_due_on->toDateString());
        $this->assertSame(TrainingProgrammeStatus::Completed, $p->fresh()->status);

        $this->actingAs($this->staffB)->post(route('hr.training.nominations.report', $n), ['report' => 'x'])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('hr.training.nominations.report', $n), ['report' => 'Learnt to keep files in the e-Office.'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->post(route('hr.training.nominations.review', $n), ['action' => 'accept'])->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr.training.nominations.review', $n), ['action' => 'return', 'note' => 'Attach the certificate.'])->assertSessionHasNoErrors();
        $this->assertSame(NominationStatus::Attended, $n->fresh()->status);
        $this->actingAs($this->staffA)->post(route('hr.training.nominations.report', $n), ['report' => 'With the certificate.'])->assertSessionHasNoErrors();
        $this->actingAs($this->hcmHead)->post(route('hr.training.nominations.review', $n), ['action' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame(NominationStatus::Completed, $n->fresh()->status);
        $this->assertTrue(StaffHistory::where('staff_record_id', $this->records[$this->staffA->id]->id)->where('kind', HistoryKind::Training->value)
            ->where('reference', $p->number)->exists());
        $this->actingAs($this->staffA)->get(route('hr.training.nominations.index', ['status' => 'mine']))->assertOk()->assertSee('Records management');
    }

    public function test_heads_nominate_their_own_staff_and_hr_approves(): void
    {
        $p = $this->openProgramme(['places' => 10]);
        $this->actingAs($this->hodA)->post(route('hr.training.programmes.nominate', $p), ['staff_record_id' => $this->records[$this->staffB->id]->id])->assertForbidden();
        $this->actingAs($this->hodA)->post(route('hr.training.programmes.nominate', $p), ['staff_record_id' => $this->records[$this->staffA->id]->id])->assertSessionHasNoErrors();
        $n = TrainingNomination::firstOrFail();
        $this->assertSame(NominationStatus::Nominated, $n->status);
        Notification::assertSentTo($this->hr, OfficeNotice::class);
        $this->actingAs($this->hodA)->post(route('hr.training.programmes.nominate', $p), ['staff_record_id' => $this->records[$this->staffA->id]->id])->assertSessionHasErrors();

        // Who sees the nomination
        $this->actingAs($this->staffA)->get(route('hr.training.nominations.show', $n))->assertOk();
        $this->actingAs($this->dirA)->get(route('hr.training.nominations.show', $n))->assertOk();
        $this->actingAs($this->staffB)->get(route('hr.training.nominations.show', $n))->assertForbidden();

        // Withdrawn before the start; a cancelled programme withdraws everyone left
        $this->actingAs($this->staffA)->post(route('hr.training.nominations.withdraw', $n), ['note' => 'On leave that week.'])->assertSessionHasNoErrors();
        $this->assertSame(NominationStatus::Withdrawn, $n->fresh()->status);
        $this->actingAs($this->hr)->post(route('hr.training.programmes.nominate', $p), ['staff_record_id' => $this->records[$this->staffA2->id]->id])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('hr.training.programmes.cancel', $p), ['note' => 'Trainer not available.'])->assertSessionHasNoErrors();
        $this->assertSame(TrainingProgrammeStatus::Cancelled, $p->fresh()->status);
        $this->assertSame(NominationStatus::Withdrawn, TrainingNomination::where('user_id', $this->staffA2->id)->first()->status);
        Notification::assertSentTo($this->staffA2, OfficeNotice::class);
    }

    public function test_reminders_and_reports(): void
    {
        $p = $this->openProgramme();
        $this->actingAs($this->hr)->post(route('hr.training.programmes.nominate', $p), ['staff_record_id' => $this->records[$this->staffA->id]->id]);
        $this->actingAs($this->staffA2)->post(route('hr.training.programmes.ask', $p));

        $this->travelTo('2026-12-11 08:55'); // the programme starts on the next working day
        Notification::fake();
        $this->artisan('training:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->staffA)['subject'], 'starts on the next working day'));
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->dirA)['subject'], 'recommendation'));

        $this->travelTo('2026-12-16 09:00');
        $n = TrainingNomination::where('user_id', $this->staffA->id)->firstOrFail();
        $this->actingAs($this->hr)->post(route('hr.training.programmes.attendance', $p), ['marks' => [$n->id => 'attended']]);
        $this->travelTo('2027-01-04 08:55');
        Notification::fake();
        $this->artisan('training:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($x) => str_contains($x->toArray($this->staffA)['subject'], 'overdue'));

        foreach (['training', 'participation', 'reports-back'] as $r) {
            $this->actingAs($this->hr)->get(route('hr.cases-reports', ['report' => $r, 'year' => 2026, 'from' => '2026-01-01', 'to' => '2026-12-31']))->assertOk();
        }
        $this->actingAs($this->hr)->get(route('hr.cases-reports', ['report' => 'training', 'year' => 2026, 'export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->hr)->get(route('hr.cases-reports', ['report' => 'discipline']))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('hr.cases-reports', ['report' => 'training']))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('hr.training.index', ['year' => 2026]))->assertOk()->assertSee('Records management');
        $this->actingAs($this->hr)->get(route('dashboard'))->assertOk()->assertSee('Discipline and training');
    }
}
