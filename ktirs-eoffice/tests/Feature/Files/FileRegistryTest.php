<?php

namespace Tests\Feature\Files;

use App\Enums\FileMovementAction;
use App\Enums\MovementAction;
use App\Models\FileItem;
use App\Models\OfficeFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class FileRegistryTest extends FileTestCase
{
    public function test_only_registry_opens_files_and_new_files_are_numbered(): void
    {
        $payload = ['title' => 'Tax policy', 'category' => 'policy', 'classification' => 'open', 'directorate_id' => $this->a->id, 'custodian_id' => $this->registry->id];

        $this->actingAs($this->staffA)->get(route('files.create'))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('files.store'), $payload)->assertForbidden();

        $this->actingAs($this->registry)->get(route('files.create'))->assertOk();
        $this->actingAs($this->registry)->post(route('files.store'), $payload + ['tags' => 'PAYE, policy; paye'])->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('files.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('files.store'), ['directorate_id' => null, 'category' => 'subject'] + $payload)->assertSessionHasNoErrors();
        $this->assertSame(['KTIRS/DIRA/POL/0001', 'KTIRS/DIRA/POL/0002', 'KTIRS/EC/SF/0001'], OfficeFile::orderBy('id')->pluck('file_number')->all());
        $this->assertSame(['PAYE', 'policy'], OfficeFile::first()->tags);
        $this->assertSame(FileMovementAction::Opened, OfficeFile::first()->movements->first()->action);

        // An existing paper file keeps the number on its jacket; numbers are unique
        $this->actingAs($this->registry)->post(route('files.store'), ['file_number' => 'KTIRS/ADM/P/123'] + $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('files.store'), ['file_number' => 'KTIRS/ADM/P/123'] + $payload)->assertSessionHasErrors('file_number');
        $this->assertTrue(OfficeFile::where('file_number', 'KTIRS/ADM/P/123')->exists());
    }

    public function test_classification_decides_who_sees_and_reads_a_file(): void
    {
        $open = $this->openFile(['title' => 'Open A']);
        $restricted = $this->openFile(['title' => 'Restricted A', 'classification' => 'restricted']);
        // Confidential files are kept by a confidential custodian, not the general Registry
        $confidential = $this->openFile(['title' => 'Confidential A', 'classification' => 'confidential', 'custodian_id' => $this->dirA->id]);
        $personal = $this->openFile(['title' => 'Personal file', 'category' => 'personal', 'classification' => 'confidential', 'directorate_id' => $this->b->id, 'custodian_id' => $this->hr->id]);
        $ecRestricted = $this->openFile(['title' => 'EC office', 'classification' => 'restricted', 'directorate_id' => null]);

        $expect = [
            // user => [files they may read], [files they may see]
            'staffA' => [[$open, $restricted], [$open, $restricted, $ecRestricted]],
            'staffB' => [[$open], [$open, $restricted, $ecRestricted]],
            'hodA' => [[$open, $restricted], [$open, $restricted, $ecRestricted]],
            'dirA' => [[$open, $restricted, $confidential], [$open, $restricted, $confidential, $ecRestricted]],
            'dirB' => [[$open, $personal], [$open, $restricted, $personal, $ecRestricted]],
            'ed' => [[$open, $restricted, $confidential, $personal, $ecRestricted], [$open, $restricted, $confidential, $personal, $ecRestricted]],
            'ec' => [[$open, $restricted, $confidential, $personal, $ecRestricted], [$open, $restricted, $confidential, $personal, $ecRestricted]],
            'hr' => [[$open, $personal], [$open, $restricted, $personal, $ecRestricted]],
            'registry' => [[$open, $restricted, $ecRestricted], [$open, $restricted, $confidential, $personal, $ecRestricted]],
        ];

        foreach ($expect as $who => [$read, $see]) {
            /** @var User $user */
            $user = $this->{$who};
            $readIds = collect($read)->filter()->pluck('id')->sort()->values()->all();
            $seeIds = collect($see)->filter()->pluck('id')->sort()->values()->all();

            // The SQL scopes and the PHP rules must agree
            $this->assertSame($readIds, OfficeFile::readableBy($user)->pluck('id')->sort()->values()->all(), "$who: readable (SQL)");
            $this->assertSame($seeIds, OfficeFile::visibleTo($user)->pluck('id')->sort()->values()->all(), "$who: visible (SQL)");
            foreach (OfficeFile::all() as $file) {
                $this->assertSame(in_array($file->id, $readIds, true), $user->can('read', $file), "$who: read {$file->title}");
                $this->assertSame(in_array($file->id, $seeIds, true), $user->can('view', $file), "$who: view {$file->title}");
            }
        }

        // Seeing without reading: the page shows the file but not its contents
        $this->actingAs($this->staffB)->get(route('files.show', $restricted))->assertOk()->assertSee('not open to you')->assertSee('Request this file');
        $this->actingAs($this->staffA)->get(route('files.show', $confidential))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('files.index'))->assertOk()->assertSee('Restricted A')->assertDontSee('Confidential A');
    }

    public function test_documents_are_filed_by_people_in_their_trail(): void
    {
        $file = $this->openFile();
        $other = $this->openFile(['title' => 'Another file']);
        $doc = $this->sent($this->staffA, $this->dirA, ['subject' => 'Budget proposal']);

        $this->actingAs($this->staffB)->post(route('documents.file', $doc), ['file_id' => $file->id])->assertForbidden();
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertSee('File it');
        $this->actingAs($this->staffA)->post(route('documents.file', $doc), ['file_id' => $file->id, 'note' => 'For the record'])->assertSessionHasNoErrors();

        $doc->refresh();
        $this->assertSame($file->id, $doc->file_id);
        $item = FileItem::sole();
        $this->assertSame([1, 'Budget proposal', $doc->reference], [$item->folio, $item->title, $item->reference]);
        $filed = $doc->movements()->where('action', MovementAction::Filed->value)->sole();
        $this->assertStringContainsString($file->file_number.' (Revenue policy guidelines), folio 1.', $filed->minute);
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertSee($file->file_number);
        $this->actingAs($this->staffA)->get(route('files.show', $file))->assertSee('Budget proposal');

        // Only Registry (or the custodian) moves it to another file
        $this->actingAs($this->staffA)->post(route('documents.file', $doc), ['file_id' => $other->id])->assertSessionHasErrors('file_id');
        $this->actingAs($this->registry)->post(route('documents.file', $doc), ['file_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $doc->fresh()->file_id);
        $this->assertSoftDeleted($item);
        $this->assertSame('Moved to '.$other->file_number, $item->fresh()->removal_reason);
        $this->assertSame(1, FileItem::where('file_id', $other->id)->sole()->folio);

        // Drafts are not filed; confidential documents only into confidential files
        $draft = $this->draft($this->staffA);
        $this->actingAs($this->staffA)->post(route('documents.file', $draft), ['file_id' => $file->id])->assertForbidden();
        $secret = $this->sent($this->staffA, $this->dirA, ['is_confidential' => true]);
        $this->actingAs($this->staffA)->post(route('documents.file', $secret), ['file_id' => $file->id])->assertSessionHasErrors('file_id');
        $sealed = $this->openFile(['title' => 'Sealed', 'classification' => 'confidential']);
        $this->actingAs($this->dirA)->post(route('documents.file', $secret), ['file_id' => $sealed->id])->assertSessionHasNoErrors();
    }

    public function test_reading_a_file_lets_you_read_what_is_filed_in_it(): void
    {
        $file = $this->openFile(['classification' => 'restricted']);
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->actingAs($this->staffA2)->get(route('documents.show', $doc))->assertForbidden();

        $this->files()->fileDocument($doc, $file, $this->staffA);
        $this->actingAs($this->staffA2)->get(route('documents.show', $doc))->assertOk();   // same directorate
        $this->actingAs($this->staffB)->get(route('documents.show', $doc))->assertForbidden();

        // While the file is issued to Staff B, they can read its documents
        $this->files()->issue($file, $this->staffB, today()->addDays(3), null, $this->registry);
        $this->actingAs($this->staffB)->get(route('documents.show', $doc))->assertOk();
        $this->files()->returnFile($file->fresh(), $this->staffB);
        $this->actingAs($this->staffB)->get(route('documents.show', $doc))->assertForbidden();
    }

    public function test_close_and_file_in_one_step(): void
    {
        $mine = $this->openFile();
        $notMine = $this->openFile(['title' => 'B only', 'classification' => 'restricted', 'directorate_id' => $this->b->id]);
        $doc = $this->sent($this->staffA, $this->dirA);

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'close', 'file_id' => $notMine->id])->assertForbidden();
        $this->assertTrue($doc->fresh()->isOpen());

        $this->actingAs($this->dirA)->post(route('documents.act', $doc), ['action' => 'close', 'minute' => 'Done.', 'file_id' => $mine->id])->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertFalse($doc->isOpen());
        $this->assertSame($mine->id, $doc->file_id);
    }

    public function test_papers_are_uploaded_into_files_and_searchable(): void
    {
        $file = $this->openFile(['classification' => 'restricted', 'tags' => ['objections']]);
        $other = $this->openFile(['title' => 'Unrelated vehicles file']);

        $this->actingAs($this->staffA)->post(route('files.papers.store', $file), [])->assertForbidden();
        $this->actingAs($this->registry)->post(route('files.papers.store', $file), [
            'title' => 'Letter from FIRS on joint audit', 'reference' => 'FIRS/KT/19/004', 'item_date' => '2019-03-04', 'tags' => 'joint audit, 2019',
            'pages' => [UploadedFile::fake()->image('p1.jpg', 800, 1100), UploadedFile::fake()->image('p2.jpg', 800, 1100)],
            'combine_photos' => '1',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('files.papers.store', $file), [
            'title' => 'Old minute sheet', 'pages' => [UploadedFile::fake()->create('minutes.pdf', 50, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->registry)->post(route('files.papers.store', $file), ['title' => 'Nothing attached'])->assertSessionHasErrors('pages');

        $paper = FileItem::where('folio', 1)->sole();
        $this->assertSame(['joint audit', '2019'], $paper->tags);
        $this->assertCount(1, $paper->attachments);   // two photos combined into one PDF
        $this->assertSame('application/pdf', $paper->attachments->first()->mime);
        $this->assertSame(2, FileItem::where('folio', 2)->sole()->folio);

        $page = $paper->attachments->first();
        $this->actingAs($this->staffA2)->get(route('files.items.attachment', [$file, $paper, $page]))->assertOk();
        $this->actingAs($this->staffB)->get(route('files.items.attachment', [$file, $paper, $page]))->assertForbidden();
        $this->actingAs($this->registry)->get(route('files.items.attachment', [$other, $paper, $page]))->assertNotFound();

        // Search finds the file by tag and the paper by its reference, for those who may read them
        $this->actingAs($this->staffA2)->get(route('files.index', ['q' => 'objections']))->assertSee($file->file_number)->assertDontSee('Unrelated vehicles file');
        $this->actingAs($this->staffA2)->get(route('files.index', ['q' => 'FIRS/KT/19']))->assertSee('Letter from FIRS on joint audit');
        $this->actingAs($this->staffB)->get(route('files.index', ['q' => 'FIRS/KT/19']))->assertDontSee('Letter from FIRS on joint audit');

        $this->actingAs($this->staffA2)->get(route('files.index-pdf', $file))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->staffB)->get(route('files.index-pdf', $file))->assertForbidden();
    }

    public function test_registry_takes_out_a_folio_with_a_reason(): void
    {
        $file = $this->openFile();
        $doc = $this->sent($this->staffA, $this->dirA);
        $item = $this->files()->fileDocument($doc, $file, $this->staffA);

        $this->actingAs($this->staffA)->delete(route('files.items.destroy', [$file, $item]), ['reason' => 'Wrong file'])->assertForbidden();
        $this->actingAs($this->registry)->delete(route('files.items.destroy', [$file, $item]), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->registry)->delete(route('files.items.destroy', [$file, $item]), ['reason' => 'Wrong file'])->assertSessionHasNoErrors();

        $this->assertSoftDeleted($item);
        $this->assertNull($doc->fresh()->file_id);
        $this->actingAs($this->registry)->get(route('files.show', $file))->assertSee('Taken out by Registry Officer')->assertSee('Wrong file');
        // Folio numbers are never reused
        $this->assertSame(2, $this->files()->fileDocument($doc->fresh(), $file->fresh(), $this->staffA)->folio);
    }

    public function test_file_lookup_lists_only_files_the_user_can_add_to(): void
    {
        $mine = $this->openFile(['title' => 'Policy A']);
        $this->openFile(['title' => 'Restricted B', 'classification' => 'restricted', 'directorate_id' => $this->b->id]);
        $this->openFile(['title' => 'Open B', 'directorate_id' => $this->b->id]);
        $closed = $this->openFile(['title' => 'Closed A']);
        $this->files()->close($closed, $this->registry, null);
        $sealed = $this->openFile(['title' => 'Sealed A', 'classification' => 'confidential']);

        $titles = fn (User $u, array $q = []) => collect($this->actingAs($u)->getJson(route('files.lookup', $q))->assertOk()->json())->pluck('title')->all();

        $this->assertSame(['Policy A'], $titles($this->staffA));
        $this->assertSame(['Policy A', 'Sealed A'], collect($titles($this->dirA))->sort()->values()->all());
        $this->assertSame(['Sealed A'], $titles($this->dirA, ['confidential' => 1]));
        $this->assertContains('Restricted B', $titles($this->registry));
        $this->assertSame(['Policy A'], $titles($this->staffA, ['q' => 'policy']));
    }

    public function test_custodian_edits_details_and_registry_changes_custodian(): void
    {
        $file = $this->openFile(['custodian_id' => $this->staffA->id]);

        $this->actingAs($this->staffA)->get(route('files.edit', $file))->assertOk()->assertDontSee('name="file_number"', false);
        $this->actingAs($this->staffA)->put(route('files.update', $file), [
            'title' => 'Renamed', 'category' => 'policy', 'directorate_id' => $this->a->id, 'location' => 'Cabinet 2', 'classification' => 'confidential',
        ])->assertSessionHasNoErrors();
        $file->refresh();
        $this->assertSame(['Renamed', 'Cabinet 2', 'open'], [$file->title, $file->location, $file->classification->value]);

        $this->actingAs($this->staffB)->get(route('files.edit', $file))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('files.custodian', $file), ['custodian_id' => $this->staffA2->id])->assertForbidden();
        $this->actingAs($this->registry)->post(route('files.custodian', $file), ['custodian_id' => $this->staffA2->id, 'note' => 'Posting'])->assertSessionHasNoErrors();
        $this->assertSame($this->staffA2->id, $file->fresh()->custodian_id);
        $this->assertSame(FileMovementAction::CustodianChanged, $file->movements()->reorder('id', 'desc')->first()->action);

        // A closed file takes nothing more until it is reopened
        $this->actingAs($this->staffA2)->post(route('files.close', $file))->assertSessionHasNoErrors();
        $this->assertTrue($file->fresh()->isClosed());
        $doc = $this->sent($this->staffA, $this->dirA);
        $this->actingAs($this->staffA)->post(route('documents.file', $doc), ['file_id' => $file->id])->assertForbidden();
        $this->actingAs($this->staffA2)->post(route('files.close', $file))->assertSessionHasNoErrors();
        $this->assertFalse($file->fresh()->isClosed());
    }

    public function test_file_pages_render(): void
    {
        $file = $this->openFile(['classification' => 'restricted']);
        $this->files()->fileDocument($this->sent($this->staffA, $this->dirA), $file, $this->staffA);

        foreach (['staffA', 'staffB', 'registry', 'ec'] as $who) {
            $this->actingAs($this->{$who})->get(route('files.index'))->assertOk();
            $this->actingAs($this->{$who})->get(route('files.show', $file))->assertOk();
            $this->actingAs($this->{$who})->get(route('dashboard'))->assertOk();
        }
        $this->actingAs($this->registry)->get(route('files.index', ['export' => 'csv']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->actingAs($this->registry)->get(route('files.edit', $file))->assertOk()->assertSee('name="file_number"', false);
    }
}
