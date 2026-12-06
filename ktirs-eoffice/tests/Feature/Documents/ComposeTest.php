<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentStatus;
use App\Enums\MovementAction;
use App\Models\Delegation;
use App\Models\Document;

class ComposeTest extends DocumentTestCase
{
    public function test_compose_page_renders_for_every_type(): void
    {
        foreach (['memo', 'letter', 'report', 'voucher', 'store_requisition'] as $type) {
            $this->actingAs($this->staffA)->get(route('documents.create', ['type' => $type]))->assertOk();
        }
    }

    public function test_sending_assigns_a_reference_and_hands_it_to_the_addressee(): void
    {
        $response = $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['cover_minute' => 'For your attention.']));

        $doc = Document::sole();
        $response->assertRedirect(route('documents.show', $doc));
        $this->assertSame('KTIRS/DIRA/MEMO/'.now()->year.'/0001', $doc->reference);
        $this->assertSame(DocumentStatus::InProgress, $doc->status);
        $this->assertSame($this->dirA->id, $doc->current_holder_id);
        $this->assertSame($this->a->id, $doc->directorate_id);
        $this->assertSame($this->deptA->id, $doc->department_id);

        $move = $doc->movements()->sole();
        $this->assertSame(MovementAction::Sent, $move->action);
        $this->assertSame('For your attention.', $move->minute);
        $this->assertSame('127.0.0.1', $move->ip);
    }

    public function test_reference_numbers_run_per_directorate_and_type(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload());
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload());
        $this->actingAs($this->staffB)->post(route('documents.store'), $this->composePayload(['addressed_to_id' => $this->dirB->id]));
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['type' => 'letter']));

        $year = now()->year;
        $this->assertEqualsCanonicalizing([
            "KTIRS/DIRA/MEMO/{$year}/0001", "KTIRS/DIRA/MEMO/{$year}/0002",
            "KTIRS/DIRB/MEMO/{$year}/0001", "KTIRS/DIRA/LTR/{$year}/0001",
        ], Document::pluck('reference')->all());
    }

    public function test_draft_is_saved_without_a_reference_and_can_be_edited_then_sent(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['intent' => 'draft', 'addressed_to_id' => null]))
            ->assertSessionHasNoErrors();
        $doc = Document::sole();
        $this->assertTrue($doc->isDraft());
        $this->assertNull($doc->reference);

        $this->actingAs($this->staffA)->get(route('drafts.index'))->assertSee('Request for vehicles');
        $this->actingAs($this->staffA)->get(route('documents.edit', $doc))->assertOk();
        $this->actingAs($this->staffB)->get(route('documents.edit', $doc))->assertForbidden();

        $this->actingAs($this->staffA)->put(route('documents.update', $doc), $this->composePayload(['subject' => 'Updated subject']))
            ->assertRedirect(route('documents.show', $doc));
        $this->assertSame('Updated subject', $doc->fresh()->subject);
        $this->assertNotNull($doc->fresh()->reference);
    }

    public function test_draft_can_be_deleted_by_its_author_only(): void
    {
        $doc = $this->draft($this->staffA);
        $this->actingAs($this->staffB)->delete(route('documents.destroy', $doc))->assertForbidden();
        $this->actingAs($this->staffA)->delete(route('documents.destroy', $doc))->assertRedirect();
        $this->assertSoftDeleted($doc);
    }

    public function test_body_html_is_sanitised(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'body' => '<div>Hello<script>alert(1)</script><a href="javascript:alert(1)" onclick="x()">link</a><strong>bold</strong></div>',
        ]));
        $body = Document::sole()->body;
        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringContainsString('<strong>bold</strong>', $body);
    }

    public function test_sending_needs_content(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['body' => '<div> </div>']))
            ->assertSessionHasErrors('body');
    }

    public function test_staff_cannot_send_directly_to_peer_in_another_directorate(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['addressed_to_id' => $this->staffB->id]))
            ->assertSessionHasErrors('addressed_to_id');
        $this->assertNull(Document::first()?->reference);
    }

    public function test_through_chain_sends_to_the_first_person_and_suggests_the_next(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'addressed_to_id' => $this->ec->id,
            'through_ids' => [$this->dirA->id, $this->ed->id],
        ]));
        $doc = Document::sole();
        $this->assertSame($this->dirA->id, $doc->current_holder_id);

        $this->actingAs($this->dirA)->get(route('documents.show', $doc))
            ->assertOk()->assertSee('Suggested:')->assertSee('The ED');
    }

    public function test_voucher_lines_are_totalled_and_payee_is_required(): void
    {
        $payload = $this->composePayload([
            'type' => 'voucher', 'body' => '',
            'items' => [
                ['description' => 'Fuel', 'quantity' => '10', 'unit_price' => '700'],
                ['description' => 'Repairs', 'quantity' => '1', 'unit_price' => '25000.50'],
                ['description' => ''],
            ],
        ]);

        $this->actingAs($this->staffA)->post(route('documents.store'), $payload)->assertSessionHasErrors('meta.payee_name');

        $payload['meta'] = ['payee_name' => 'ABC Motors', 'payee_account' => '0123456789'];
        $this->actingAs($this->staffA)->post(route('documents.store'), $payload)->assertSessionHasNoErrors();

        $doc = Document::where('status', '!=', 'draft')->sole();
        $this->assertSame('32000.50', $doc->total_amount);
        $this->assertCount(2, $doc->items);
        $this->assertStringContainsString('/PV/', $doc->reference);
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertSee('ABC Motors')->assertSee('32,000.50');
    }

    public function test_store_requisition_needs_quantities(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'type' => 'store_requisition', 'body' => '', 'items' => [['description' => 'A4 paper', 'quantity' => '']],
        ]))->assertSessionHasErrors('items');

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'type' => 'store_requisition', 'body' => '', 'items' => [['description' => 'A4 paper', 'quantity' => '5', 'unit' => 'ream']],
            'meta' => ['store' => 'Main Store'],
        ]))->assertSessionHasNoErrors();
        $this->assertStringContainsString('/SRQ/', Document::where('status', '!=', 'draft')->sole()->reference);
    }

    public function test_delegate_can_write_on_behalf_of_principal(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true]);

        $this->actingAs($this->staffA2)->post(route('documents.store'), $this->composePayload([
            'author_id' => $this->dirA->id, 'addressed_to_id' => $this->ed->id,
        ]))->assertSessionHasNoErrors();

        $doc = Document::sole();
        $this->assertSame($this->dirA->id, $doc->created_by);
        $this->assertSame($this->staffA2->id, $doc->composed_by);
        $move = $doc->movements()->sole();
        $this->assertSame($this->dirA->id, $move->from_user_id);
        $this->assertSame($this->staffA2->id, $move->acted_by_id);
        $this->assertStringContainsString('on behalf of', $move->actorLabel());
    }

    public function test_cannot_write_on_behalf_without_delegation(): void
    {
        $this->actingAs($this->staffA2)->post(route('documents.store'), $this->composePayload(['author_id' => $this->dirA->id]))
            ->assertSessionHasErrors('author_id');
    }

    public function test_cc_recipients_see_it_under_copied(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['cc_ids' => [$this->staffB->id]]));
        $this->actingAs($this->staffB)->get(route('copied.index'))->assertOk()->assertSee('Request for vehicles');
        $this->actingAs($this->staffB)->get(route('documents.show', Document::sole()))->assertOk();
    }
}
