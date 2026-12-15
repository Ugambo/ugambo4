<?php

namespace Tests\Feature\Records;

use App\Enums\Rank;
use App\Models\Attachment;
use App\Models\Taxpayer;
use App\Models\User;
use App\Services\Files\FileService;
use App\Support\Attachments;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Documents\DocumentTestCase;

class GlobalSearchTest extends DocumentTestCase
{
    private User $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = $this->userOfRank(Rank::Staff, ['name' => 'Registry Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::REGISTRY);
    }

    public function test_documents_are_found_by_their_text_and_attachments_but_only_when_visible(): void
    {
        $mine = $this->sent($this->staffA, $this->dirA, ['subject' => 'Quarterly returns', 'body' => '<div>The hotel consumption levy fell short.</div>']);
        $theirs = $this->sent($this->staffB, $this->dirB, ['subject' => 'Levy matters', 'body' => '<div>The hotel consumption levy in B.</div>']);
        $scan = Attachments::store(UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf'), $mine, $this->staffA);
        $scan->forceFill(['text' => 'Schedule of arrears owed by Gamma Motors Limited', 'text_status' => Attachment::TEXT_DONE])->save();

        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'hotel levy']))->assertOk()
            ->assertSee('Quarterly returns')->assertDontSee('Levy matters')
            ->assertSee('<mark', false);
        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'Gamma motors']))->assertOk()
            ->assertSee('Quarterly returns')->assertSee('In scan.pdf');
        $this->actingAs($this->ec)->get(route('search.index', ['q' => 'hotel levy']))->assertSee('Quarterly returns')->assertSee('Levy matters');
        // Every word must appear
        $this->actingAs($this->ec)->get(route('search.index', ['q' => 'hotel zebra']))->assertSee('Nothing found');
        // The full documents search with filters is still there
        $this->actingAs($this->staffA)->get(route('search.documents', ['q' => 'Quarterly']))->assertOk()->assertSee('Quarterly returns');
        $this->assertNotNull($theirs);
    }

    public function test_files_people_and_modules_follow_their_own_access_rules(): void
    {
        $files = app(FileService::class);
        $files->open(['title' => 'Zebra crossing project', 'category' => 'project', 'classification' => 'open', 'directorate_id' => $this->a->id, 'custodian_id' => $this->registry->id], $this->registry);
        $files->open(['title' => 'Zebra investigation', 'category' => 'legal', 'classification' => 'confidential', 'directorate_id' => $this->b->id, 'custodian_id' => $this->registry->id], $this->registry);
        $this->userOfRank(Rank::Staff, ['name' => 'Zainab Zebra', 'designation' => 'Tax Officer']);
        Taxpayer::create(['name' => 'Zebra Logistics Ltd', 'tin' => '1234567890', 'type' => 'business', 'created_by' => $this->registry->id]);

        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'zebra']))->assertOk()
            ->assertSee('Zebra crossing project')->assertDontSee('Zebra investigation')
            ->assertSee('Zainab Zebra')
            ->assertDontSee('Zebra Logistics');   // staff A does not work with taxpayers
        $this->actingAs($this->registry)->get(route('search.index', ['q' => 'zebra']))->assertSee('Zebra investigation');

        // Searching one module only
        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'zebra', 'in' => 'people']))->assertSee('Zainab Zebra')->assertDontSee('Zebra crossing project');
        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'zebra', 'in' => 'taxpayers']))->assertSessionHasErrors('in');
    }

    public function test_snippets_are_escaped_and_short_terms_ignored(): void
    {
        $this->sent($this->staffA, $this->dirA, ['subject' => 'Note', 'body' => '<div>Payment of &lt;img src=x onerror=alert(1)&gt; levy</div>']);
        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'levy']))->assertOk()->assertDontSee('<img src=x', false);
        $this->actingAs($this->staffA)->get(route('search.index', ['q' => 'a']))->assertSee('Type at least');
    }
}
