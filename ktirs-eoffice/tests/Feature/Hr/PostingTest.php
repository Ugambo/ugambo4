<?php

namespace Tests\Feature\Hr;

use App\Enums\MovementAction;
use App\Models\Posting;

class PostingTest extends HrTestCase
{
    public function test_posting_effective_today_moves_the_officer_and_hands_over_open_items(): void
    {
        $ownMemo = $this->sent($this->staffA, $this->dirA);          // written in A: stays with A
        $holding = $this->sent($this->staffA2, $this->staffA);       // open item held by staffA

        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $this->record($this->staffA)), [
            'to_directorate_id' => $this->b->id, 'effective_date' => today()->toDateString(), 'reference' => 'KTIRS/HR/P/12',
        ])->assertSessionHasErrors('handover_to_id');

        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $this->record($this->staffA)), [
            'to_directorate_id' => $this->b->id, 'effective_date' => today()->toDateString(), 'reference' => 'KTIRS/HR/P/12',
            'handover_to_id' => $this->staffA2->id,
        ])->assertSessionHasNoErrors();

        $user = $this->staffA->fresh();
        $this->assertSame($this->b->id, $user->directorate_id);
        $this->assertNull($user->department_id);

        $posting = Posting::firstOrFail();
        $this->assertSame('applied', $posting->status);
        $this->assertSame($this->a->id, $posting->from_directorate_id);
        $this->assertSame(1, $posting->items_handed_over);

        $holding->refresh();
        $this->assertSame($this->staffA2->id, $holding->current_holder_id);
        $this->assertSame(MovementAction::HandedOver, $holding->movements()->reorder('id', 'desc')->first()->action);

        // Documents stay with the unit they were written in; the officer keeps their own work
        $this->assertSame($this->a->id, $ownMemo->fresh()->directorate_id);
        $this->actingAs($user)->get(route('documents.show', $ownMemo))->assertOk();
        $this->actingAs($user)->get(route('documents.show', $holding))->assertOk(); // handled earlier
        $this->assertTrue($this->staffA->notifications()->exists());
    }

    public function test_headship_and_register_access_follow_the_unit(): void
    {
        $memoInA = $this->sent($this->staffA2, $this->staffA);
        $this->actingAs($this->dirA)->get(route('register.index'))->assertSee($memoInA->reference);

        // Director A is posted to head Directorate B; Director B leaves B's headship by being posted to A
        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $this->record($this->dirA)), [
            'to_directorate_id' => $this->b->id, 'head_of' => 'directorate', 'effective_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertNull($this->a->fresh()->head_user_id);
        $this->assertSame($this->dirA->id, $this->b->fresh()->head_user_id);
        $this->actingAs($this->dirA->fresh())->get(route('register.index'))->assertDontSee($memoInA->reference);
    }

    public function test_future_posting_waits_for_its_date_and_can_be_cancelled(): void
    {
        $record = $this->record($this->staffB);
        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $record), [
            'to_directorate_id' => $this->a->id, 'to_department_id' => $this->deptA->id, 'new_designation' => 'Assessment Officer',
            'effective_date' => today()->addDays(10)->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->b->id, $this->staffB->fresh()->directorate_id);
        // Only one waiting posting at a time
        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $record), ['to_directorate_id' => $this->a->id, 'effective_date' => today()->addDays(20)->toDateString()])
            ->assertSessionHasErrors('effective_date');

        $this->travel(10)->days();
        $this->artisan('hr:apply-postings')->assertSuccessful();
        $user = $this->staffB->fresh();
        $this->assertSame($this->deptA->id, $user->department_id);
        $this->assertSame('Assessment Officer', $user->designation);
        $this->assertSame(today()->toDateString(), $record->fresh()->date_posted_to_current->toDateString());

        $posting = $this->record($this->staffA2)->postings()->create([
            'to_directorate_id' => $this->b->id, 'effective_date' => today()->addMonth(),
        ]);
        $posting->forceFill(['status' => 'scheduled', 'staff_record_id' => $this->record($this->staffA2)->id])->save();
        $this->actingAs($this->hr)->post(route('hr.postings.cancel', $posting))->assertRedirect();
        $this->assertSame('cancelled', $posting->fresh()->status);
        $this->artisan('hr:apply-postings');
        $this->assertSame($this->a->id, $this->staffA2->fresh()->directorate_id);
    }

    public function test_posting_validation(): void
    {
        $record = $this->record($this->staffA);
        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $record), [
            'to_directorate_id' => $this->a->id, 'to_department_id' => $this->deptA->id, 'effective_date' => today()->toDateString(),
        ])->assertSessionHasErrors('to_directorate_id'); // current unit

        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $record), [
            'to_directorate_id' => $this->b->id, 'to_department_id' => $this->deptA->id, 'effective_date' => today()->toDateString(),
        ])->assertSessionHasErrors('to_department_id');

        $this->actingAs($this->dirA)->post(route('hr.staff.postings.store', $record), [
            'to_directorate_id' => $this->b->id, 'effective_date' => today()->toDateString(),
        ])->assertForbidden();
    }

    public function test_postings_register_lists_and_exports(): void
    {
        $this->actingAs($this->hr)->post(route('hr.staff.postings.store', $this->record($this->staffB)), [
            'to_directorate_id' => $this->a->id, 'effective_date' => today()->addDay()->toDateString(), 'reference' => 'PST/77',
        ]);
        $this->actingAs($this->hr)->get(route('hr.postings.index'))->assertOk()->assertSee('PST/77');
        $this->assertStringContainsString('PST/77', $this->actingAs($this->hr)->get(route('hr.postings.index', ['export' => 'csv']))->streamedContent());
        // Director A heads A: sees postings of A's staff only
        $this->actingAs($this->dirA)->get(route('hr.postings.index'))->assertOk()->assertDontSee('PST/77');
    }
}
