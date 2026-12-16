<?php

namespace Tests\Feature\Documents;

use App\Enums\MovementAction;
use App\Models\Document;

class VersionsTest extends DocumentTestCase
{
    public function test_drafts_and_the_sent_text_are_kept_and_drafts_stay_private(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['intent' => 'draft', 'body' => '<div>First words.</div>']))->assertSessionHasNoErrors();
        $doc = Document::latest('id')->first();
        $this->assertSame(1, $doc->versions()->count());

        // A second save by the same person soon after replaces the draft version
        $this->actingAs($this->staffA)->put(route('documents.update', $doc), $this->composePayload(['intent' => 'draft', 'body' => '<div>Second words.</div>']))->assertSessionHasNoErrors();
        $this->assertSame(1, $doc->versions()->count());
        $this->travel(20)->minutes();
        $this->actingAs($this->staffA)->put(route('documents.update', $doc), $this->composePayload(['intent' => 'draft', 'body' => '<div>Third words, longer.</div>']))->assertSessionHasNoErrors();
        $this->assertSame(2, $doc->versions()->count());

        // Put back to version 1, then send
        $this->actingAs($this->staffA)->post(route('documents.versions.restore', [$doc, $doc->versions()->first()]))->assertRedirect(route('documents.edit', $doc));
        $this->assertStringContainsString('Second words', $doc->fresh()->body);
        $this->actingAs($this->staffA)->put(route('documents.update', $doc), $this->composePayload(['body' => '<div>Second words.</div>']))->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'draft', 'sent'], $doc->versions()->pluck('stage')->all(), 'The restored text, unchanged, is the one sent');

        // The Director sees only the sent version; the author sees them all
        $this->actingAs($this->dirA)->get(route('documents.versions', $doc))->assertOk()->assertSee('Sent')->assertDontSee('Draft saved');
        $draft = $doc->versions()->where('stage', 'draft')->first();
        $this->actingAs($this->dirA)->get(route('documents.versions.show', [$doc, $draft]))->assertNotFound();
        $this->actingAs($this->staffA)->get(route('documents.versions.show', [$doc, $draft]))->assertOk();
        $this->actingAs($this->staffB)->get(route('documents.versions', $doc))->assertForbidden();
    }

    public function test_a_returned_document_is_revised_by_its_author_and_the_change_shown(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['body' => '<div>Please approve two vehicles for Monday.</div>']);
        $this->actingAs($this->staffA)->get(route('documents.revise', $doc))->assertForbidden();

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'return', 'to_user_id' => $this->staffA->id, 'minute' => 'Say which day.'])->assertSessionHasNoErrors();
        $this->actingAs($this->dirA)->get(route('documents.revise', $doc))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertSee('Revise it');

        $this->actingAs($this->staffA)->put(route('documents.revise.update', $doc), ['subject' => $doc->subject, 'body' => $doc->body, 'note' => 'No change'])
            ->assertSessionHasErrors('body');
        $this->actingAs($this->staffA)->put(route('documents.revise.update', $doc), ['subject' => $doc->subject, 'body' => '<div>Please approve two vehicles for Tuesday 4 March.</div>', 'note' => 'Gave the day.'])
            ->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertStringContainsString('Tuesday', $doc->body);
        $this->assertSame(['sent', 'revised'], $doc->versions()->pluck('stage')->all(), 'The text as first sent is kept before the revision');
        $this->assertSame(MovementAction::Revised, $doc->movements->last()->action);
        $this->assertSame($this->staffA->id, $doc->current_holder_id, 'Still with the author, who passes it on');

        $revised = $doc->versions()->where('stage', 'revised')->first();
        $this->actingAs($this->dirA)->get(route('documents.versions.show', [$doc, $revised]))->assertOk()
            ->assertSee('What changed from version 1 to 2')->assertSee('Monday', false)->assertSee('Tuesday 4 March', false)->assertSee('Gave the day.');

        // Passed on again, it can no longer be revised
        $this->actingAs($this->staffA)->post(route('documents.act', $doc), ['action' => 'forward', 'to_user_id' => $this->dirA->id])->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->get(route('documents.revise', $doc->fresh()))->assertForbidden();
    }
}
