<?php

namespace Tests\Feature\Records;

use App\Enums\Rank;
use App\Models\Document;
use App\Models\LetterTemplate;
use App\Models\User;
use App\Support\Roles;
use Tests\Feature\Documents\DocumentTestCase;

class LetterTemplateTest extends DocumentTestCase
{
    private User $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = $this->userOfRank(Rank::Staff, ['name' => 'Registry Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::REGISTRY);
    }

    private function template(array $attributes = []): LetterTemplate
    {
        $t = new LetterTemplate(array_merge([
            'name' => 'Invitation to a meeting', 'document_type' => 'memo', 'subject' => 'Meeting on [[subject]]',
            'body' => '<div>Dated {date}. From {author}, {author_designation}, {office}.</div>', 'is_active' => true,
        ], $attributes));
        $t->created_by = $this->registry->id;
        $t->save();

        return $t;
    }

    public function test_registry_keeps_templates_for_every_office_and_a_director_only_their_own(): void
    {
        $this->actingAs($this->staffA)->get(route('records.templates.create'))->assertForbidden();

        $this->actingAs($this->registry)->post(route('records.templates.store'), [
            'name' => 'Acknowledgment', 'document_type' => 'outgoing', 'subject' => 'RE: [[their subject]]',
            'body' => '<div>We acknowledge your letter.</div><script>alert(1)</script>', 'salutation' => 'Dear Sir/Madam,', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $t = LetterTemplate::sole();
        $this->assertNull($t->directorate_id);
        $this->assertSame(['salutation' => 'Dear Sir/Madam,'], $t->meta);
        $this->assertStringNotContainsString('<script', $t->body);

        // Director A: only Directorate A's templates
        $this->actingAs($this->dirA)->post(route('records.templates.store'), [
            'name' => 'Assessment notice cover', 'document_type' => 'memo', 'subject' => 'Cover', 'body' => '<div>Text</div>', 'directorate_id' => $this->b->id,
        ])->assertSessionHasErrors('directorate_id');
        $this->actingAs($this->dirA)->post(route('records.templates.store'), [
            'name' => 'Assessment notice cover', 'document_type' => 'memo', 'subject' => 'Cover', 'body' => '<div>Text</div>', 'directorate_id' => $this->a->id, 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->dirA)->get(route('records.templates.edit', $t))->assertForbidden();

        // Offered: everyone's to all, Directorate A's only to its staff
        $this->actingAs($this->staffA)->get(route('records.templates.index'))->assertOk()->assertSee('Acknowledgment')->assertSee('Assessment notice cover');
        $this->actingAs($this->staffB)->get(route('records.templates.index'))->assertOk()->assertSee('Acknowledgment')->assertDontSee('Assessment notice cover');
    }

    public function test_starting_from_a_template_fills_it_in_and_blanks_must_be_completed(): void
    {
        $t = $this->template();
        $other = $this->template(['name' => 'B only', 'directorate_id' => $this->b->id]);

        $this->actingAs($this->staffA)->get(route('documents.create', ['template' => $t->id]))->assertOk()
            ->assertSee('Meeting on [[subject]]', false)
            ->assertSee('From Staff A', false)
            ->assertSee(today()->format('j F Y'))
            ->assertSee('Directorate A')
            ->assertSee('Complete the parts in [[double brackets]]', false);
        $this->assertSame(1, $t->fresh()->uses_count);

        // A template of another office is not applied
        $this->actingAs($this->staffA)->get(route('documents.create', ['template' => $other->id]))->assertOk()->assertDontSee('Meeting on');

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['subject' => 'Meeting on [[subject]]']))
            ->assertSessionHasErrors('subject');
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['body' => '<div>Bring [[what to bring]].</div>']))
            ->assertSessionHasErrors('body');
        // A draft may keep its blanks
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['intent' => 'draft', 'subject' => 'Meeting on [[subject]]']))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload(['subject' => 'Meeting on the 2027 budget']))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Document::count());
    }

    public function test_removing_a_template_keeps_it_out_of_the_lists(): void
    {
        $t = $this->template();
        $this->actingAs($this->registry)->delete(route('records.templates.destroy', $t))->assertRedirect();
        $this->assertSoftDeleted($t);
        session()->forget('status');
        $this->actingAs($this->staffA)->get(route('records.templates.index'))->assertOk()->assertDontSee('Invitation to a meeting');
        $this->actingAs($this->staffA)->get(route('documents.create', ['template' => $t->id]))->assertOk()->assertDontSee('Meeting on');
    }
}
