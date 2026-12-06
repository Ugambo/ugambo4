<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentStatus;
use App\Enums\MovementAction;
use App\Services\Routing;

class WorkflowTest extends DocumentTestCase
{
    private function act($user, $doc, array $data)
    {
        return $this->actingAs($user)->post(route('documents.act', $doc), $data);
    }

    public function test_upward_route_ends_with_final_ec_approval(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['addressed_to_id' => $this->ec->id]);

        $this->act($this->dirA, $doc, ['action' => 'approve', 'signing_secret' => 'Password123', 'minute' => 'Recommended.', 'to_user_id' => $this->ed->id])->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame(DocumentStatus::InProgress, $doc->status, 'Approval with forwarding is not final');
        $this->assertSame($this->ed->id, $doc->current_holder_id);

        $this->act($this->ed, $doc, ['action' => 'approve', 'signing_secret' => 'Password123', 'minute' => 'Supported.', 'to_user_id' => $this->ec->id])->assertSessionHasNoErrors();
        $this->act($this->ec, $doc->fresh(), ['action' => 'approve', 'signing_secret' => 'Password123', 'minute' => 'Approved.', 'to_user_id' => $this->dirA->id])->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertSame(DocumentStatus::Approved, $doc->status);
        $this->assertTrue($doc->isFinallyApproved());
        $this->assertSame($this->ec->id, $doc->final_approved_by);
        $this->assertSame($this->dirA->id, $doc->current_holder_id, 'EC can send it on for execution');

        // No approval or rejection after the EC's
        $this->act($this->dirA, $doc, ['action' => 'approve', 'signing_secret' => 'Password123'])->assertForbidden();
        $this->act($this->dirA, $doc, ['action' => 'reject', 'minute' => 'No'])->assertSessionHasErrors('action');

        $this->assertSame(
            ['sent', 'approved', 'forwarded', 'approved', 'forwarded', 'approved', 'forwarded'],
            $doc->movements()->pluck('action')->map->value->all()
        );
    }

    public function test_director_approval_without_forwarding_approves_at_that_level(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->act($this->dirA, $doc, ['action' => 'approve', 'signing_secret' => 'Password123', 'minute' => 'Approved.'])->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertSame(DocumentStatus::Approved, $doc->status);
        $this->assertFalse($doc->isFinallyApproved());
        $this->assertSame($this->dirA->id, $doc->current_holder_id);

        // It can still go up for a higher approval
        $this->act($this->dirA, $doc, ['action' => 'forward', 'to_user_id' => $this->ed->id])->assertSessionHasNoErrors();
        $this->act($this->ed, $doc->fresh(), ['action' => 'approve', 'signing_secret' => 'Password123'])->assertSessionHasNoErrors();
        $this->assertSame($this->ed->id, $doc->fresh()->final_approved_by);
    }

    public function test_downward_route_from_ec_to_staff(): void
    {
        $doc = $this->sent($this->ec, $this->ed);
        $this->act($this->ed, $doc, ['action' => 'forward', 'to_user_id' => $this->dirB->id, 'minute' => 'For action.'])->assertSessionHasNoErrors();
        $this->act($this->dirB, $doc->fresh(), ['action' => 'forward', 'to_user_id' => $this->staffB->id])->assertSessionHasNoErrors();
        $this->act($this->staffB, $doc->fresh(), ['action' => 'note', 'minute' => 'Done.'])->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertSame(DocumentStatus::Closed, $doc->status);
        $this->assertNull($doc->current_holder_id);
    }

    public function test_staff_and_hod_cannot_approve_or_reject(): void
    {
        $doc = $this->sent($this->staffA, $this->hodA);
        $this->act($this->hodA, $doc, ['action' => 'approve', 'signing_secret' => 'Password123'])->assertForbidden();
        $this->act($this->hodA, $doc, ['action' => 'reject', 'minute' => 'No'])->assertSessionHasErrors('action');
        $this->actingAs($this->hodA)->get(route('documents.show', $doc))->assertOk()->assertDontSee('>Approve</button>', false);
    }

    public function test_only_the_holder_can_act(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->act($this->staffA, $doc, ['action' => 'note'])->assertForbidden();
        $this->act($this->dirB, $doc, ['action' => 'note'])->assertForbidden();
    }

    public function test_forwarding_respects_the_routing_rules(): void
    {
        $doc = $this->sent($this->staffA2, $this->staffA);
        $this->act($this->staffA, $doc, ['action' => 'forward', 'to_user_id' => $this->staffB->id])->assertSessionHasErrors('to_user_id');
        $this->act($this->staffA, $doc, ['action' => 'forward', 'to_user_id' => $this->hr->id])->assertSessionHasNoErrors();
    }

    public function test_permitted_recipients(): void
    {
        $routing = app(Routing::class);
        $ids = $routing->permittedQuery($this->staffA)->pluck('id');

        $this->assertTrue($ids->contains($this->staffA2->id), 'own directorate');
        $this->assertTrue($ids->contains($this->dirB->id), 'any directorate head');
        $this->assertTrue($ids->contains($this->hr->id), 'HR');
        $this->assertTrue($ids->contains($this->ec->id), 'higher rank');
        $this->assertFalse($ids->contains($this->staffB->id), 'peer elsewhere');
        $this->assertFalse($ids->contains($this->staffA->id), 'not themselves');

        $this->assertTrue($routing->permittedQuery($this->ec)->pluck('id')->contains($this->staffB->id), 'executives to anyone');
    }

    public function test_suggested_next_recipient_by_rank(): void
    {
        $routing = app(Routing::class);
        $this->assertTrue($routing->suggestedNext($this->staffA)->is($this->hodA));
        $this->assertTrue($routing->suggestedNext($this->staffA2)->is($this->dirA));
        $this->assertTrue($routing->suggestedNext($this->hodA)->is($this->dirA));
        $this->assertTrue($routing->suggestedNext($this->dirA)->is($this->ed));
        $this->assertTrue($routing->suggestedNext($this->ed)->is($this->ec));
        $this->assertNull($routing->suggestedNext($this->ec));
    }

    public function test_return_only_to_earlier_people_with_a_reason(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->act($this->dirA, $doc, ['action' => 'forward', 'to_user_id' => $this->ed->id]);

        $this->act($this->ed, $doc->fresh(), ['action' => 'return', 'to_user_id' => $this->staffA->id])->assertSessionHasErrors('minute');
        $this->act($this->ed, $doc->fresh(), ['action' => 'return', 'to_user_id' => $this->dirB->id, 'minute' => 'x'])->assertSessionHasErrors('to_user_id');
        $this->act($this->ed, $doc->fresh(), ['action' => 'clarify', 'to_user_id' => $this->staffA->id, 'minute' => 'Which hotels?'])->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertSame($this->staffA->id, $doc->current_holder_id);
        $this->assertSame(MovementAction::ClarificationRequested, $doc->movements->last()->action);

        // The author answers by forwarding it back up
        $this->act($this->staffA, $doc, ['action' => 'forward', 'to_user_id' => $this->ed->id, 'minute' => 'The ten listed.'])->assertSessionHasNoErrors();
    }

    public function test_rejection_needs_a_reason_and_ends_the_journey(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->act($this->dirA, $doc, ['action' => 'reject'])->assertSessionHasErrors('minute');
        $this->act($this->dirA, $doc, ['action' => 'reject', 'minute' => 'Not in budget.'])->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertSame(DocumentStatus::Rejected, $doc->status);
        $this->assertNull($doc->current_holder_id);
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertSee('Not in budget.');
    }

    public function test_recall_only_until_first_recipient_opens_it(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->actingAs($this->staffA)->post(route('documents.recall', $doc))->assertRedirect(route('documents.edit', $doc));
        $this->assertTrue($doc->fresh()->isDraft());
        $this->assertSame(MovementAction::Recalled, $doc->fresh()->movements->last()->action);

        // Send again; once the Director opens it, recall is no longer possible
        $this->flow()->send($doc->fresh(), $this->staffA, $this->staffA, $this->dirA);
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertOk();
        $this->assertNotNull($doc->movements()->where('action', 'sent')->reorder('id', 'desc')->first()->read_at);
        $this->actingAs($this->staffA)->post(route('documents.recall', $doc))->assertForbidden();
    }

    public function test_recall_keeps_the_reference(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $reference = $doc->reference;
        $this->flow()->recall($doc, $this->staffA, $this->staffA);
        $this->flow()->send($doc->fresh(), $this->staffA, $this->staffA, $this->dirA);
        $this->assertSame($reference, $doc->fresh()->reference);
    }

    public function test_cc_can_comment_but_not_act(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->flow()->addCopies($doc, $this->staffA, [$this->staffB->id]);

        $this->actingAs($this->staffB)->post(route('documents.comment', $doc), ['minute' => 'Noted from B.'])->assertRedirect();
        $this->assertSame(MovementAction::Commented, $doc->fresh()->movements->last()->action);
        $this->assertSame($this->dirA->id, $doc->fresh()->current_holder_id, 'comments do not move it');
        $this->act($this->staffB, $doc, ['action' => 'note'])->assertForbidden();

        $this->actingAs($this->dirB)->post(route('documents.comment', $doc), ['minute' => 'x'])->assertForbidden();
    }

    public function test_holder_can_copy_people_in(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->actingAs($this->dirA)->post(route('documents.copies', $doc), ['cc_ids' => [$this->staffB->id]])->assertRedirect();
        $this->assertTrue($doc->ccUsers()->whereKey($this->staffB->id)->exists());
        $this->actingAs($this->dirB)->post(route('documents.copies', $doc), ['cc_ids' => [$this->hr->id]])->assertForbidden();
    }

    public function test_every_movement_is_audited(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->act($this->dirA, $doc, ['action' => 'forward', 'to_user_id' => $this->ed->id, 'minute' => 'Up.']);

        $this->assertDatabaseHas('activity_log', ['log_name' => 'documents', 'subject_id' => $doc->id, 'causer_id' => $this->dirA->id]);
    }
}
