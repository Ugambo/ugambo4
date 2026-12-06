<?php

namespace Tests\Feature\Circulars;

use App\Enums\CircularStatus;
use App\Enums\Rank;
use App\Models\Circular;
use App\Models\FileItem;
use App\Models\OfficeFile;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Files\FileService;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

class CircularTest extends DocumentTestCase
{
    protected OfficeFile $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = app(FileService::class)->open(['title' => 'Circulars and staff notices', 'category' => 'administrative',
            'classification' => 'open', 'directorate_id' => null, 'custodian_id' => $this->ec->id], $this->ec);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'intent' => 'publish',
            'issuer_id' => $this->ec->id,
            'title' => 'Closing time during Ramadan',
            'body' => '<div>Offices close at 3 pm.</div>',
            'audience' => 'all',
            'requires_ack' => '1',
            'file_id' => $this->file->id,
            'signing_secret' => UserFactory::PASSWORD,
        ], $overrides);
    }

    public function test_the_ec_publishes_a_signed_circular_to_all_staff(): void
    {
        Notification::fake();
        $ictAdmin = $this->admin();
        $this->actingAs($this->ec)->post(route('circulars.store'), $this->payload())->assertSessionHasNoErrors();

        $c = Circular::sole();
        $this->assertFalse($c->reads()->where('user_id', $ictAdmin->id)->exists(), 'ICT admin logins are not staff');
        $this->assertSame(CircularStatus::Published, $c->status);
        $this->assertMatchesRegularExpression('#/EC/CIR/\d{4}/0001$#', $c->reference);
        $this->assertSame(User::active()->count() - 1, $c->recipients_count);
        $this->assertSame($c->recipients_count, $c->reads()->count());
        $this->assertNotNull($c->reads()->where('user_id', $this->ec->id)->value('acknowledged_at'), 'The issuer has read it');
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($c->pdf_path));
        $this->assertSame(hash('sha256', Storage::disk('local')->get($c->pdf_path)), $c->pdf_sha256);

        $item = FileItem::sole();
        $this->assertSame([$this->file->id, $c->id, $c->reference], [$item->file_id, $item->circular_id, $item->reference]);
        $this->assertSame(1, $item->attachments()->count());

        Notification::assertSentTo($this->staffB, OfficeNotice::class);
        Notification::assertNotSentTo($this->ec, OfficeNotice::class);

        $this->get(route('verify.show', $c->verification_code))->assertOk()->assertSee('Genuine circular')->assertSee($c->reference);
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertSee('Closing time during Ramadan')->assertSee('New');
    }

    public function test_staff_read_and_acknowledge_and_the_issuer_follows_up(): void
    {
        $this->actingAs($this->ec)->post(route('circulars.store'), $this->payload())->assertSessionHasNoErrors();
        $c = Circular::sole();

        $this->assertSame(1, Circular::waitingFor($this->staffA)->count());
        $this->actingAs($this->staffA)->get(route('circulars.show', $c))->assertOk()->assertSee('I acknowledge')->assertDontSee('Export CSV');
        $this->assertNotNull($c->reads()->where('user_id', $this->staffA->id)->value('read_at'));
        $this->assertSame(1, Circular::waitingFor($this->staffA)->count(), 'Still to acknowledge');

        $this->actingAs($this->staffA)->post(route('circulars.acknowledge', $c))->assertSessionHasNoErrors();
        $this->assertSame(0, Circular::waitingFor($this->staffA)->count());

        $this->actingAs($this->ec)->get(route('circulars.show', $c))->assertOk()
            ->assertSee('Who has acknowledged it')->assertSee('Staff B')->assertDontSee('Staff A</li>', false);

        Notification::fake();
        $this->actingAs($this->ec)->post(route('circulars.remind', $c))->assertSessionHasNoErrors();
        Notification::assertSentTo($this->staffB, OfficeNotice::class);
        Notification::assertNotSentTo($this->staffA, OfficeNotice::class);
        $this->actingAs($this->ec)->post(route('circulars.remind', $c))->assertSessionHas('status', 'Nobody to remind: everyone has responded or was reminded in the last day.');

        $csv = $this->actingAs($this->ec)->get(route('circulars.readers', $c))->streamedContent();
        $this->assertStringContainsString('Staff A', $csv);
        $this->actingAs($this->staffA)->get(route('circulars.readers', $c))->assertForbidden();
    }

    public function test_who_may_issue_and_to_whom(): void
    {
        $this->actingAs($this->staffA)->get(route('circulars.create'))->assertForbidden();

        $files = app(FileService::class);
        $dirAFile = $files->open(['title' => 'DIRA notices', 'category' => 'administrative', 'classification' => 'open',
            'directorate_id' => $this->a->id, 'custodian_id' => $this->dirA->id], $this->dirA);
        $hrFile = $files->open(['title' => 'Training', 'category' => 'administrative', 'classification' => 'open',
            'directorate_id' => $this->b->id, 'custodian_id' => $this->hr->id], $this->hr);

        // A Director: own directorate or chosen people only
        $this->actingAs($this->dirA)->post(route('circulars.store'), $this->payload(['issuer_id' => $this->dirA->id]))
            ->assertSessionHasErrors('audience');
        $this->actingAs($this->dirA)->post(route('circulars.store'), $this->payload(['issuer_id' => $this->dirA->id, 'audience' => 'directorates', 'directorate_ids' => [$this->b->id]]))
            ->assertSessionHasErrors('audience');
        $this->actingAs($this->dirA)->post(route('circulars.store'), $this->payload(['issuer_id' => $this->dirA->id, 'audience' => 'directorates', 'directorate_ids' => [$this->a->id], 'title' => 'DIRA notice', 'file_id' => $dirAFile->id]))
            ->assertSessionHasNoErrors();

        $c = Circular::where('title', 'DIRA notice')->sole();
        $this->assertStringContainsString('/DIRA/CIR/', $c->reference);
        $to = $c->reads()->pluck('user_id');
        $this->assertTrue($to->contains($this->staffA->id));
        $this->assertTrue($to->contains($this->ed->id), 'The ED over the directorate gets it');
        $this->assertFalse($to->contains($this->staffB->id));
        $this->actingAs($this->staffB)->get(route('circulars.show', $c))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('circulars.index'))->assertSee('DIRA notice');
        $this->actingAs($this->staffB)->get(route('circulars.index'))->assertDontSee('DIRA notice');

        // HR may address chosen people
        $this->giveSignature($this->hr);
        $this->actingAs($this->hr)->post(route('circulars.store'), $this->payload(['issuer_id' => $this->hr->id, 'audience' => 'users', 'user_ids' => [$this->staffB->id], 'title' => 'Training nomination', 'file_id' => $hrFile->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Circular::where('title', 'Training nomination')->sole()->recipients_count);
    }

    public function test_a_pa_drafts_and_the_principal_publishes_with_their_pin(): void
    {
        $pa = $this->userOfRank(Rank::Staff, ['name' => 'PA to EC', 'pa_to_id' => $this->ec->id]);
        $this->actingAs($pa)->get(route('circulars.create'))->assertOk()->assertSee('Send to the issuer to publish');

        Notification::fake();
        $this->actingAs($pa)->post(route('circulars.store'), $this->payload(['intent' => 'submit', 'signing_secret' => null]))->assertSessionHasNoErrors();
        $c = Circular::sole();
        $this->assertTrue($c->isDraft());
        $this->assertSame([$this->ec->id, $pa->id], [$c->issued_by, $c->created_by]);
        Notification::assertSentTo($this->ec, OfficeNotice::class);

        // Only the issuer publishes; a wrong PIN is refused
        $this->actingAs($pa)->post(route('circulars.publish', $c), ['signing_secret' => UserFactory::PASSWORD])->assertForbidden();
        $this->actingAs($pa)->post(route('circulars.store'), $this->payload(['title' => 'Other']))->assertSessionHasErrors('signing_secret');
        $this->actingAs($this->ec)->post(route('circulars.publish', $c), ['signing_secret' => 'wrong'])->assertSessionHasErrors('signing_secret');
        $this->assertTrue($c->fresh()->isDraft());

        $this->actingAs($this->ec)->post(route('circulars.publish', $c), ['signing_secret' => UserFactory::PASSWORD])->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->isPublished());
        $this->actingAs($pa)->get(route('circulars.show', $c))->assertOk()->assertSee('Export CSV');
        $this->actingAs($pa)->get(route('circulars.edit', $c))->assertForbidden();
    }

    public function test_a_circular_needs_its_file_and_can_be_withdrawn(): void
    {
        config(['eoffice.require_file' => '1']);
        $this->actingAs($this->ec)->post(route('circulars.store'), $this->payload(['file_id' => null]))->assertSessionHasErrors('file_id');
        $this->actingAs($this->ec)->post(route('circulars.store'), $this->payload(['intent' => 'draft', 'file_id' => null]))->assertSessionHasNoErrors();
        $this->assertTrue(Circular::sole()->isDraft());

        $c = Circular::sole();
        $this->actingAs($this->ec)->put(route('circulars.update', $c), $this->payload())->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertTrue($c->isPublished());

        $this->actingAs($this->staffA)->post(route('circulars.withdraw', $c), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->ec)->post(route('circulars.withdraw', $c), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->ec)->post(route('circulars.withdraw', $c), ['reason' => 'Superseded'])->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->isWithdrawn());
        $this->assertSame(0, Circular::waitingFor($this->staffA)->count());
        $this->get(route('verify.show', $c->verification_code))->assertSee('withdrawn');
        $this->actingAs($this->staffA)->get(route('circulars.show', $c))->assertSee('Superseded');
    }
}
