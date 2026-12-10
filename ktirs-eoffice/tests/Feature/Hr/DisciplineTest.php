<?php

namespace Tests\Feature\Hr;

use App\Enums\DisciplineStatus;
use App\Enums\HistoryKind;
use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\DisciplinaryCase;
use App\Models\StaffHistory;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Human Capital Management (HCMD) has a Director (who decides minor penalties) and a discipline officer.
 * Directorate A: Director A, HOD A over the Assessment unit with Staff A in it, and Staff A2 with no unit.
 */
class DisciplineTest extends DocumentTestCase
{
    private User $hcmHead;

    private User $officer;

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
        $this->officer = $this->userOfRank(Rank::Staff, ['name' => 'Discipline Officer', 'directorate_id' => $hcmd->id])->assignRole(Roles::DISCIPLINE_OFFICER);
        foreach ([$this->staffA, $this->staffA2, $this->staffB, $this->hodA, $this->dirA] as $u) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'file_number' => 'KT'.$u->id, 'surname' => explode(' ', $u->name)[1] ?? 'Officer', 'first_name' => explode(' ', $u->name)[0],
                'rank' => $u->rank, 'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active',
            ]);
        }
        Notification::fake();
    }

    private function issue(User $by, User $to, array $extra = []): DisciplinaryCase
    {
        $this->actingAs($by)->post(route('hr.discipline.store'), $extra + [
            'staff_record_id' => $this->records[$to->id]->id, 'category' => 'lateness', 'subject' => 'Late coming',
            'allegation' => 'You came late on five days last week.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return DisciplinaryCase::latest('id')->firstOrFail();
    }

    public function test_query_reply_and_minor_penalty_decided_by_the_head_of_human_capital_management(): void
    {
        $case = $this->issue($this->hodA, $this->staffA);
        $this->assertSame(DisciplineStatus::Query, $case->status);
        $this->assertSame('2026-12-10', $case->reply_due_on->toDateString()); // 3 working days
        $this->assertStringStartsWith('KTIRS/HCMD/DSC/2026/', $case->number);
        Notification::assertSentTo($this->staffA, OfficeNotice::class);
        Notification::assertSentTo($this->officer, OfficeNotice::class);

        // Confidential: the officer, those over them and HR's discipline staff; nobody else
        $this->actingAs($this->staffA)->get(route('hr.discipline.show', $case))->assertOk()->assertSee('Your reply is awaited');
        $this->actingAs($this->dirA)->get(route('hr.discipline.show', $case))->assertOk();
        $this->actingAs($this->officer)->get(route('hr.discipline.show', $case))->assertOk();
        $this->actingAs($this->staffA2)->get(route('hr.discipline.show', $case))->assertForbidden();
        $this->actingAs($this->dirB)->get(route('hr.discipline.show', $case))->assertForbidden();
        $this->actingAs($this->hr)->get(route('hr.discipline.show', $case))->assertForbidden();

        $this->actingAs($this->staffA)->post(route('hr.discipline.reply', $case), ['reply' => 'The buses were on strike.'])->assertSessionHasNoErrors();
        $this->assertSame(DisciplineStatus::Replied, $case->fresh()->status);
        $this->actingAs($this->staffA)->post(route('hr.discipline.consider', $case), ['outcome' => 'close', 'note' => 'x'])->assertForbidden();

        $this->actingAs($this->hodA)->post(route('hr.discipline.consider', $case), ['outcome' => 'decide', 'penalty' => 'warning', 'note' => 'The strike was one day only.'])
            ->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(DisciplineStatus::Decision, $case->status);
        $this->assertSame('hcm', $case->decision_level);
        // The officer does not see the deliberations
        $this->actingAs($this->staffA)->get(route('hr.discipline.show', $case))->assertOk()->assertSee('Being considered')->assertDontSee('The strike was one day only.');
        $this->actingAs($this->officer)->get(route('hr.discipline.show', $case))->assertSee('The strike was one day only.');

        $this->actingAs($this->ec)->get(route('hr.discipline.index', ['status' => 'to_me']))->assertOk()->assertDontSee($case->number);
        $this->actingAs($this->hcmHead)->get(route('hr.discipline.index', ['status' => 'to_me']))->assertOk()->assertSee($case->number);
        $this->actingAs($this->hcmHead)->post(route('hr.discipline.decide', $case), ['penalty' => 'warning', 'decision' => 'You are warned to keep to the hours of work.'])
            ->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(DisciplineStatus::Decided, $case->status);
        $this->assertSame('2026-12-21', $case->appeal_due_on->toDateString()); // 10 working days
        $this->assertTrue(StaffHistory::where('staff_record_id', $case->staff_record_id)->where('kind', HistoryKind::Discipline->value)->where('reference', $case->number)->exists());

        foreach (['query', 'decision'] as $kind) {
            $this->actingAs($this->staffA)->get(route('hr.discipline.letter', [$case, $kind]))->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->actingAs($this->staffA)->get(route('hr.discipline.letter', [$case, 'appeal']))->assertNotFound();

        // No appeal by the date: the morning reminders close it
        $this->travelTo('2026-12-22 08:50');
        $this->artisan('discipline:reminders')->assertSuccessful();
        $this->assertSame(DisciplineStatus::Closed, $case->fresh()->status);
    }

    public function test_who_may_issue_a_query(): void
    {
        // Not over the officer, the officer themselves, staff with no one under them
        $this->actingAs($this->dirB)->post(route('hr.discipline.store'), [
            'staff_record_id' => $this->records[$this->staffA->id]->id, 'category' => 'other', 'subject' => 'x', 'allegation' => 'y',
        ])->assertForbidden();
        $this->actingAs($this->staffA)->get(route('hr.discipline.create'))->assertForbidden();
        $this->actingAs($this->hodA)->post(route('hr.discipline.store'), [
            'staff_record_id' => $this->records[$this->hodA->id]->id, 'category' => 'other', 'subject' => 'x', 'allegation' => 'y',
        ])->assertForbidden();
        // HOD A heads the Assessment unit only; Director A is over the whole department
        $this->actingAs($this->hodA)->post(route('hr.discipline.store'), [
            'staff_record_id' => $this->records[$this->staffA2->id]->id, 'category' => 'other', 'subject' => 'x', 'allegation' => 'y',
        ])->assertForbidden();
        $this->issue($this->dirA, $this->staffA2);
        // The discipline officer may query anyone in service, but not someone who has left
        $this->records[$this->staffB->id]->forceFill(['status' => 'retired'])->save();
        $this->actingAs($this->officer)->post(route('hr.discipline.store'), [
            'staff_record_id' => $this->records[$this->staffB->id]->id, 'category' => 'other', 'subject' => 'x', 'allegation' => 'y',
        ])->assertForbidden();
        $this->actingAs($this->dirA)->get(route('hr.staff.show', $this->records[$this->staffA->id]))->assertOk()->assertSee('Issue a query');
    }

    public function test_panel_heavy_penalty_by_the_ec_and_appeal(): void
    {
        $case = $this->issue($this->officer, $this->staffA2, ['category' => 'financial', 'subject' => 'Imprest not retired']);
        $this->actingAs($this->staffA2)->post(route('hr.discipline.reply', $case), ['reply' => 'I spent it on the office.']);
        $this->actingAs($this->officer)->post(route('hr.discipline.consider', $case), ['outcome' => 'panel', 'note' => 'Needs a hearing.'])->assertSessionHasNoErrors();
        $this->assertSame(DisciplineStatus::Panel, $case->fresh()->status);

        $this->actingAs($this->officer)->post(route('hr.discipline.panel', $case), [
            'chair_id' => $this->staffA2->id, 'hearing_on' => '2026-12-10', 'hearing_venue' => 'Room 1',
        ])->assertSessionHasErrors('chair_id');
        $this->actingAs($this->officer)->post(route('hr.discipline.panel', $case), [
            'chair_id' => $this->dirB->id, 'members' => [$this->hodA->id], 'hearing_on' => '2026-12-10', 'hearing_time' => '10:00', 'hearing_venue' => 'Room 1',
        ])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->dirB, OfficeNotice::class);
        // The chair and members see the whole case; the officer sees the hearing but not who sits
        $this->actingAs($this->dirB)->get(route('hr.discipline.show', $case))->assertOk();
        $this->actingAs($this->staffA2)->get(route('hr.discipline.show', $case))->assertSee('Room 1')->assertDontSee('Director B');

        $this->travelTo('2026-12-10 15:00');
        $this->actingAs($this->dirB)->post(route('hr.discipline.panel-report', $case), ['report' => 'The panel found the allegation proved.', 'penalty' => 'suspension'])
            ->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame('ec', $case->decision_level);
        $this->actingAs($this->staffA2)->get(route('hr.discipline.show', $case))->assertDontSee('The panel found the allegation proved.');
        $this->actingAs($this->hcmHead)->post(route('hr.discipline.decide', $case), ['penalty' => 'warning', 'decision' => 'x'])->assertForbidden();

        $this->actingAs($this->ec)->post(route('hr.discipline.decide', $case), ['penalty' => 'suspension', 'decision' => 'Suspended for one month without pay.'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(DisciplineStatus::Decided, $case->status);
        $this->assertTrue($case->events()->where('internal', true)->where('body', 'like', 'HR to change%')->exists());

        $this->actingAs($this->staffA2)->post(route('hr.discipline.appeal', $case), ['appeal' => 'The money was spent on the office; I have the receipts now.'])->assertSessionHasNoErrors();
        $this->assertSame(DisciplineStatus::Appeal, $case->fresh()->status);
        $this->actingAs($this->officer)->post(route('hr.discipline.appeal-decision', $case), ['outcome' => 'upheld', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('hr.discipline.appeal-decision', $case), ['outcome' => 'varied', 'penalty' => 'suspension', 'note' => 'x'])->assertSessionHasErrors('penalty');
        $this->actingAs($this->ec)->post(route('hr.discipline.appeal-decision', $case), ['outcome' => 'varied', 'penalty' => 'reprimand', 'note' => 'Receipts produced.'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(DisciplineStatus::Closed, $case->status);
        $this->assertSame('reprimand', $case->finalPenalty()->value);
        $this->actingAs($this->staffA2)->get(route('hr.discipline.letter', [$case, 'appeal']))->assertOk();
    }

    public function test_a_heavier_penalty_than_the_head_of_hcm_may_impose_goes_to_the_ec(): void
    {
        $case = $this->issue($this->hodA, $this->staffA);
        $this->travelTo('2026-12-11 09:00'); // the reply is overdue
        $this->actingAs($this->hodA)->post(route('hr.discipline.consider', $case), ['outcome' => 'close', 'note' => 'x'])->assertSessionHasErrors('outcome');
        $this->actingAs($this->hodA)->post(route('hr.discipline.consider', $case), ['outcome' => 'decide', 'penalty' => 'caution', 'note' => 'No reply.'])->assertSessionHasNoErrors();
        $this->assertSame('hcm', $case->fresh()->decision_level);

        $this->actingAs($this->hcmHead)->post(route('hr.discipline.decide', $case), ['penalty' => 'deferment', 'decision' => 'Repeated lateness; defer the increment.'])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame(DisciplineStatus::Decision, $case->status);
        $this->assertSame('ec', $case->decision_level);
        $this->assertSame('deferment', $case->recommended_penalty->value);
        Notification::assertSentTo($this->ec, OfficeNotice::class);
    }

    public function test_internal_notes_papers_withdrawal_and_reports(): void
    {
        $case = $this->issue($this->officer, $this->staffA);
        $this->actingAs($this->officer)->post(route('hr.discipline.comment', $case), ['body' => 'Check the gate register too.'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->post(route('hr.discipline.comment', $case), ['body' => 'I need more time to reply.'])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->get(route('hr.discipline.show', $case))->assertDontSee('Check the gate register too.')->assertSee('I need more time to reply.');
        $this->actingAs($this->dirA)->get(route('hr.discipline.show', $case))->assertSee('Check the gate register too.');

        $this->actingAs($this->staffA)->post(route('hr.discipline.withdraw', $case), ['note' => 'x'])->assertForbidden();
        $this->actingAs($this->officer)->post(route('hr.discipline.withdraw', $case), ['note' => 'Wrong officer.'])->assertSessionHasNoErrors();
        $this->assertSame(DisciplineStatus::Withdrawn, $case->fresh()->status);

        $this->actingAs($this->officer)->get(route('hr.cases-reports', ['report' => 'discipline']))->assertOk()->assertSee('By department');
        $this->actingAs($this->officer)->get(route('hr.cases-reports', ['report' => 'discipline', 'export' => 'csv']))->assertOk();
        $this->actingAs($this->dirA)->get(route('hr.cases-reports', ['report' => 'discipline']))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('hr.discipline.index', ['status' => 'all']))->assertOk()->assertSee($case->number);
        $this->actingAs($this->staffB)->get(route('hr.discipline.index'))->assertForbidden();
    }

    public function test_reminders_chase_an_overdue_reply_and_a_waiting_decision(): void
    {
        $case = $this->issue($this->hodA, $this->staffA);
        $this->travelTo('2026-12-11 08:50');
        Notification::fake();
        $this->artisan('discipline:reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->staffA)['subject'], 'overdue'));
        Notification::assertSentTo($this->hodA, OfficeNotice::class);
        Notification::assertSentTo($this->officer, OfficeNotice::class);

        $this->actingAs($this->hodA)->post(route('hr.discipline.consider', $case), ['outcome' => 'decide', 'penalty' => 'caution', 'note' => 'No reply.']);
        $this->travelTo('2026-12-21 08:50');
        Notification::fake();
        $this->artisan('discipline:reminders')->assertSuccessful();
        Notification::assertSentTo($this->hcmHead, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->hcmHead)['subject'], 'for your decision'));
        Notification::assertNotSentTo($this->ec, OfficeNotice::class);
    }
}
