<?php

namespace Tests\Feature\Documents;

use App\Models\Delegation;
use App\Models\Document;
use App\Models\User;
use App\Support\Roles;
use Spatie\Activitylog\Models\Activity;

class VisibilityTest extends DocumentTestCase
{
    public function test_trail_members_can_view_outsiders_cannot(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA);

        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertOk();
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertOk();
        $this->actingAs($this->ec)->get(route('documents.show', $doc))->assertOk();
        $this->actingAs($this->staffB)->get(route('documents.show', $doc))->assertForbidden();
        $this->actingAs($this->staffA2)->get(route('documents.show', $doc))->assertForbidden();
    }

    public function test_drafts_are_private_to_the_author(): void
    {
        $doc = $this->draft($this->staffA);
        $this->actingAs($this->ec)->get(route('documents.show', $doc))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertRedirect(route('documents.edit', $doc));
    }

    public function test_confidential_only_trail_and_ec(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['is_confidential' => true]);

        // ED supervises A (register reader) and admins/auditors hold "audit documents": still no access
        $auditor = User::factory()->create()->assignRole(Roles::AUDITOR);
        $admin = $this->admin();
        foreach ([$this->ed, $this->hodA, $auditor, $admin, $this->staffB] as $user) {
            $this->actingAs($user)->get(route('documents.show', $doc))->assertForbidden();
        }
        $this->actingAs($this->ec)->get(route('documents.show', $doc))->assertOk();
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertOk();

        // Copied people are not enough either
        $this->flow()->addCopies($doc, $this->staffA, [$this->staffB->id]);
        $this->actingAs($this->staffB)->get(route('documents.show', $doc))->assertForbidden();

        // Search never leaks it
        $this->actingAs($this->ed)->get(route('search.index', ['q' => 'Test memo']))->assertDontSee($doc->reference);
    }

    public function test_confidential_view_by_ec_outside_trail_is_logged(): void
    {
        $doc = $this->sent($this->staffA, $this->dirA, ['is_confidential' => true]);
        $this->actingAs($this->ec)->get(route('documents.show', $doc))->assertOk();
        $this->assertDatabaseHas('activity_log', ['subject_id' => $doc->id, 'causer_id' => $this->ec->id, 'description' => 'Viewed a confidential document (outside its trail)']);

        // Views by people in its trail are recorded too
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertOk();
        $entry = Activity::where('event', 'confidential_view')->where('causer_id', $this->dirA->id)->sole();
        $this->assertSame('Viewed a confidential document', $entry->description);
        $this->assertTrue($entry->properties['in_trail']);
    }

    public function test_directorate_register_for_heads_and_supervising_ed(): void
    {
        $open = $this->sent($this->staffA, $this->staffA2, ['subject' => 'Open matter']);
        $secret = $this->sent($this->staffA, $this->staffA2, ['subject' => 'Secret matter', 'is_confidential' => true]);
        $otherDir = $this->sent($this->staffB, $this->dirB, ['subject' => 'B matter']);

        foreach ([$this->dirA, $this->ed, $this->hodA] as $reader) {
            $this->actingAs($reader)->get(route('register.index'))->assertOk()
                ->assertSee('Open matter')->assertDontSee('Secret matter');
            $this->actingAs($reader)->get(route('documents.show', $open))->assertOk();
            $this->actingAs($reader)->get(route('documents.show', $secret))->assertForbidden();
        }
        $this->actingAs($this->dirA)->get(route('register.index'))->assertDontSee('B matter');
        $this->actingAs($this->dirA)->get(route('documents.show', $otherDir))->assertForbidden();
        $this->actingAs($this->staffA2)->get(route('register.index'))->assertForbidden();
    }

    public function test_register_can_be_turned_off(): void
    {
        config(['eoffice.registers.heads' => false, 'eoffice.registers.supervising_ed' => false]);
        $doc = $this->sent($this->staffA, $this->staffA2);
        $this->actingAs($this->dirA)->get(route('documents.show', $doc))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('register.index'))->assertForbidden();
    }

    public function test_delegate_sees_and_acts_for_principal_on_behalf_of(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true]);
        $doc = $this->sent($this->staffA, $this->dirA);

        $this->actingAs($this->staffA2)->get(route('inbox.index'))->assertSee('Test memo')->assertSee('For Director A');
        $this->actingAs($this->staffA2)->get(route('documents.show', $doc))->assertOk()->assertSee('on behalf of');

        $this->actingAs($this->staffA2)->post(route('documents.act', $doc), ['action' => 'forward', 'minute' => 'Seen. Forwarded.', 'to_user_id' => $this->ed->id])
            ->assertSessionHasNoErrors();

        $move = $doc->fresh()->movements->firstWhere('action.value', 'forwarded');
        $this->assertSame($this->dirA->id, $move->from_user_id);
        $this->assertSame($this->staffA2->id, $move->acted_by_id);
        $this->assertSame('Staff A2 on behalf of Director A', $move->actorLabel());
    }

    public function test_delegate_cannot_approve_because_approval_is_a_signature(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true]);
        $this->giveSignature($this->staffA2);
        $doc = $this->sent($this->staffA, $this->dirA);

        $this->actingAs($this->staffA2)->get(route('documents.show', $doc))->assertSee('must approve it in person');
        $this->actingAs($this->staffA2)->post(route('documents.act', $doc), ['action' => 'approve', 'signing_secret' => 'Password123'])
            ->assertForbidden();
        $this->assertSame(0, $doc->signatures()->count());
    }

    public function test_delegate_cannot_see_or_act_on_confidential(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today(), 'is_active' => true]);
        $doc = $this->sent($this->staffA, $this->dirA, ['is_confidential' => true]);

        $this->actingAs($this->staffA2)->get(route('inbox.index'))->assertDontSee('Test memo');
        $this->actingAs($this->staffA2)->get(route('documents.show', $doc))->assertForbidden();
        $this->actingAs($this->staffA2)->post(route('documents.act', $doc), ['action' => 'note'])->assertForbidden();
    }

    public function test_expired_delegation_gives_nothing(): void
    {
        Delegation::create(['principal_id' => $this->dirA->id, 'delegate_id' => $this->staffA2->id, 'starts_on' => today()->subDays(10), 'ends_on' => today()->subDay(), 'is_active' => true]);
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->actingAs($this->staffA2)->post(route('documents.act', $doc), ['action' => 'note'])->assertForbidden();
    }

    public function test_search_returns_only_visible_documents(): void
    {
        $this->sent($this->staffA, $this->dirA, ['subject' => 'Hotel audit']);
        $this->sent($this->staffB, $this->dirB, ['subject' => 'Hotel levy']);

        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'Hotel']))
            ->assertSee('Hotel audit')->assertDontSee('Hotel levy');
        $this->actingAs($this->ec)->get(route('search.index', ['q' => 'Hotel']))
            ->assertSee('Hotel audit')->assertSee('Hotel levy');
    }

    public function test_visible_to_scope_matches_the_policy(): void
    {
        $docs = collect([
            $this->sent($this->staffA, $this->dirA),
            $this->sent($this->staffA, $this->dirA, ['is_confidential' => true]),
            $this->sent($this->staffB, $this->dirB),
            $this->sent($this->staffA2, $this->hodA),
        ]);
        $this->flow()->addCopies($docs[2], $this->staffB, [$this->staffA->id]);

        foreach ([$this->ec, $this->ed, $this->dirA, $this->hodA, $this->staffA, $this->staffA2, $this->dirB, $this->staffB, $this->hr] as $user) {
            $byScope = Document::visibleTo($user)->pluck('id')->sort()->values()->all();
            $byPolicy = $docs->filter(fn ($d) => $user->can('view', $d->fresh()))->pluck('id')->sort()->values()->all();
            $this->assertSame($byPolicy, $byScope, "Mismatch for {$user->name}");
        }
    }
}
