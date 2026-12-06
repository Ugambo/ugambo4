<?php

namespace Tests\Feature\Registry;

use App\Enums\DocumentType;
use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\OfficeFile;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Files\FileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

/** The EC and each ED have P.A.s who keep their office's letters, dispatches and files. */
class PersonalAssistantTest extends RegistryTestCase
{
    protected User $paEc;

    protected User $paEd;

    protected Directorate $c;

    protected function setUp(): void
    {
        parent::setUp();
        // Directorate C has no ED, so it is in the EC's office
        $this->c = Directorate::factory()->create(['name' => 'Directorate C', 'abbreviation' => 'DIRC']);
        $this->paEc = $this->userOfRank(Rank::Staff, ['name' => 'PA to EC', 'pa_to_id' => $this->ec->id]);
        $this->paEd = $this->userOfRank(Rank::Staff, ['name' => 'PA to ED', 'pa_to_id' => $this->ed->id]);
    }

    public function test_office_of_a_pa(): void
    {
        $this->assertTrue($this->paEd->paCovers($this->a->id));
        $this->assertTrue($this->paEd->paCovers($this->b->id));
        $this->assertFalse($this->paEd->paCovers(null));
        $this->assertFalse($this->paEd->paCovers($this->c->id));
        $this->assertTrue($this->paEc->paCovers(null));
        $this->assertTrue($this->paEc->paCovers($this->c->id));
        $this->assertFalse($this->paEc->paCovers($this->a->id));
        $this->assertFalse($this->staffA->isPa());
    }

    public function test_letters_belong_to_the_office_they_are_addressed_to(): void
    {
        $toEc = $this->logLetter();
        $toDirA = $this->logLetter(['to_user_id' => $this->dirA->id, 'subject' => 'Letter for Director A']);

        $this->assertSame($this->ec->id, $toEc->office_id);
        $this->assertSame($this->ed->id, $toDirA->office_id, 'Director A is in the ED\'s office');
    }

    public function test_a_pa_logs_letters_for_their_principal(): void
    {
        $this->actingAs($this->paEc)->get(route('incoming.create'))->assertOk()->assertSee('Log an incoming letter');
        // Registry sends the EC's letters to the EC's P.A. by default
        $this->actingAs($this->registry)->get(route('incoming.create'))->assertOk()->assertSee('P.A. to The EC');
        $this->actingAs($this->staffA)->get(route('incoming.create'))->assertForbidden();

        $this->actingAs($this->paEc)->post(route('incoming.store'), $this->letterPayload([
            'scans' => [UploadedFile::fake()->create('letter.pdf', 50, 'application/pdf')],
        ]))->assertSessionHasNoErrors();

        $doc = Document::where('type', DocumentType::Incoming->value)->sole();
        $this->assertSame($this->paEc->id, $doc->created_by);
        $this->assertSame($this->ec->id, $doc->office_id);
        $this->assertSame($this->ec->id, $doc->current_holder_id);
    }

    public function test_a_pa_sees_only_their_office_letters(): void
    {
        $toEc = $this->logLetter(['subject' => 'Letter for the Chairman']);
        $toDirA = $this->logLetter(['to_user_id' => $this->dirA->id, 'subject' => 'Letter for Director A']);
        $secret = $this->logLetter(['to_user_id' => $this->dirA->id, 'subject' => 'Secret letter', 'is_confidential' => '1']);

        $this->actingAs($this->paEd)->get(route('incoming.index'))->assertOk()
            ->assertSee('Letter for Director A')->assertDontSee('Letter for the Chairman');
        $this->actingAs($this->paEd)->get(route('documents.show', $toDirA))->assertOk();
        $this->actingAs($this->paEd)->get(route('documents.show', $toEc))->assertForbidden();
        $this->actingAs($this->paEd)->get(route('documents.show', $secret))->assertForbidden();
        $this->actingAs($this->paEd)->get(route('incoming.slip', $toDirA))->assertOk();
        $this->actingAs($this->paEd)->get(route('incoming.slip', $toEc))->assertForbidden();

        $this->actingAs($this->paEc)->get(route('incoming.index'))->assertOk()
            ->assertSee('Letter for the Chairman')->assertDontSee('Letter for Director A')->assertSee('Office of the Executive Chairman');
        $this->actingAs($this->registry)->get(route('incoming.index'))->assertSee('Letter for the Chairman')->assertSee('Letter for Director A');

        $this->assertTrue(Document::visibleTo($this->paEd)->whereKey($toDirA->id)->exists());
        $this->assertFalse(Document::visibleTo($this->paEd)->whereKey($toEc->id)->exists());
        $this->assertFalse(Document::visibleTo($this->paEd)->whereKey($secret->id)->exists());
    }

    public function test_letters_are_dispatched_through_the_signers_office(): void
    {
        Notification::fake();
        $doc = $this->approvedLetter();
        $this->actingAs($this->dirA)->post(route('documents.send-for-dispatch', $doc))->assertSessionHasNoErrors();

        $dispatch = Dispatch::sole();
        $this->assertSame($this->ed->id, $dispatch->office_id);
        $this->assertSame($this->ed->id, $doc->fresh()->office_id);
        Notification::assertSentTo([$this->registry, $this->paEd], OfficeNotice::class);
        Notification::assertNotSentTo($this->paEc, OfficeNotice::class);

        $this->actingAs($this->paEd)->get(route('dispatch.index'))->assertSee($dispatch->dispatch_number);
        $this->actingAs($this->paEc)->get(route('dispatch.index'))->assertDontSee($dispatch->dispatch_number);
        $this->actingAs($this->paEc)->get(route('dispatch.show', $dispatch))->assertForbidden();

        $this->assertTrue($this->paEd->can('update', $dispatch));
        $this->assertFalse($this->paEc->can('update', $dispatch));
        $this->actingAs($this->paEd)->post(route('dispatch.dispatched', $dispatch), [
            'method' => 'hand', 'dispatched_at' => now()->subMinutes(5)->format('Y-m-d H:i'), 'courier_name' => 'Office messenger',
        ])->assertSessionHasNoErrors();
        $this->assertSame('dispatched', $dispatch->fresh()->status->value);
    }

    public function test_a_pa_keeps_their_office_files(): void
    {
        $files = app(FileService::class);
        $restricted = $files->open(['title' => 'DIRB budget', 'category' => 'subject', 'classification' => 'restricted',
            'directorate_id' => $this->b->id, 'custodian_id' => $this->registry->id], $this->registry);
        $secret = $files->open(['title' => 'DIRB discipline', 'category' => 'subject', 'classification' => 'confidential',
            'directorate_id' => $this->b->id, 'custodian_id' => $this->registry->id], $this->registry);

        $this->assertTrue($this->paEd->can('read', $restricted));
        $this->assertTrue($this->paEd->can('manage', $restricted));
        $this->assertFalse($this->paEd->can('read', $secret));
        $this->assertFalse($this->paEc->can('read', $restricted));
        $this->assertTrue(OfficeFile::readableBy($this->paEd)->whereKey($restricted->id)->exists());
        $this->assertFalse(OfficeFile::readableBy($this->paEc)->whereKey($restricted->id)->exists());

        // Opens files for the office only, and keeps them by default
        $this->actingAs($this->paEd)->get(route('files.create'))->assertOk()->assertDontSee('Office of the Executive Chairman');
        $this->actingAs($this->paEd)->post(route('files.store'), ['title' => 'EC matters', 'category' => 'subject', 'classification' => 'open',
            'custodian_id' => $this->paEd->id])->assertSessionHasErrors('directorate_id');
        $this->actingAs($this->paEd)->post(route('files.store'), ['title' => 'DIRA matters', 'category' => 'subject', 'classification' => 'open',
            'directorate_id' => $this->a->id, 'custodian_id' => $this->paEd->id])->assertSessionHasNoErrors();
        $this->assertSame($this->paEd->id, OfficeFile::where('title', 'DIRA matters')->sole()->custodian_id);
        $this->actingAs($this->staffA)->get(route('files.create'))->assertForbidden();
    }

    public function test_admin_sets_who_a_pa_works_for(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.users.edit', $this->paEd))->assertOk()->assertSee('P.A. to');
        $this->actingAs($admin)->get(route('admin.users.show', $this->paEd))->assertOk()->assertSee('The ED');
    }
}
