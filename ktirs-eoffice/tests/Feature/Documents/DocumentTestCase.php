<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\DocumentWorkflow;
use App\Support\DemoSignature;
use App\Support\Roles;
use App\Support\SignatureImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A small organisation: EC, one ED supervising two directorates (A, B), each
 * with a Director and two staff (A also has an HOD), plus an HR officer.
 */
abstract class DocumentTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $ec;

    protected User $ed;

    protected User $dirA;

    protected User $hodA;

    protected User $staffA;

    protected User $staffA2;

    protected User $dirB;

    protected User $staffB;

    protected User $hr;

    protected Directorate $a;

    protected Directorate $b;

    protected Department $deptA;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->ec = $this->userOfRank(Rank::ExecutiveChairman, ['name' => 'The EC']);
        $this->ed = $this->userOfRank(Rank::ExecutiveDirector, ['name' => 'The ED']);

        $this->a = Directorate::factory()->create(['name' => 'Directorate A', 'abbreviation' => 'DIRA', 'supervising_ed_id' => $this->ed->id]);
        $this->b = Directorate::factory()->create(['name' => 'Directorate B', 'abbreviation' => 'DIRB', 'supervising_ed_id' => $this->ed->id]);
        $this->deptA = Department::factory()->create(['directorate_id' => $this->a->id, 'name' => 'Assessment']);

        $this->dirA = $this->userOfRank(Rank::Director, ['name' => 'Director A', 'directorate_id' => $this->a->id]);
        $this->hodA = $this->userOfRank(Rank::HeadOfDepartment, ['name' => 'HOD A', 'directorate_id' => $this->a->id, 'department_id' => $this->deptA->id]);
        $this->staffA = $this->userOfRank(Rank::Staff, ['name' => 'Staff A', 'directorate_id' => $this->a->id, 'department_id' => $this->deptA->id]);
        $this->staffA2 = $this->userOfRank(Rank::Staff, ['name' => 'Staff A2', 'directorate_id' => $this->a->id]);
        $this->dirB = $this->userOfRank(Rank::Director, ['name' => 'Director B', 'directorate_id' => $this->b->id]);
        $this->staffB = $this->userOfRank(Rank::Staff, ['name' => 'Staff B', 'directorate_id' => $this->b->id]);
        $this->hr = $this->userOfRank(Rank::Staff, ['name' => 'HR Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::HR);

        $this->a->update(['head_user_id' => $this->dirA->id]);
        $this->b->update(['head_user_id' => $this->dirB->id]);
        $this->deptA->update(['head_user_id' => $this->hodA->id]);

        foreach ([$this->ec, $this->ed, $this->dirA, $this->dirB] as $approver) {
            $this->giveSignature($approver);
        }
    }

    protected function giveSignature(User $user): User
    {
        SignatureImage::storeFor($user, SignatureImage::normalise(DemoSignature::png($user->name), removeWhite: false));

        return $user->refresh();
    }

    protected function flow(): DocumentWorkflow
    {
        return app(DocumentWorkflow::class);
    }

    /** A draft written by $author (not yet sent). */
    protected function draft(User $author, array $attributes = []): Document
    {
        $doc = new Document(array_merge([
            'type' => DocumentType::Memo,
            'subject' => 'Test memo',
            'body' => '<div>Body text</div>',
        ], $attributes));
        $doc->created_by = $author->id;
        $doc->composed_by = $author->id;
        $doc->directorate_id = $author->directorate_id;
        $doc->department_id = $author->department_id;
        $doc->save();

        return $doc;
    }

    /** A memo from $author already sent to $to. */
    protected function sent(User $author, User $to, array $attributes = []): Document
    {
        $doc = $this->draft($author, $attributes + ['addressed_to_id' => $to->id]);
        $this->flow()->send($doc, $author, $author, $to, 'Please see.');

        return $doc->fresh();
    }

    /** Every OfficeNotice sent under Notification::fake() links to a route that builds with its parameters. */
    protected function assertNoticeLinksBuild(): void
    {
        $n = 0;
        foreach (Notification::sentNotifications() as $byKey) {
            foreach ($byKey as $byClass) {
                foreach ($byClass[OfficeNotice::class] ?? [] as $sent) {
                    $this->assertNotEmpty(route($sent['notification']->route, $sent['notification']->params));
                    $n++;
                }
            }
        }
        $this->assertGreaterThan(0, $n, 'No notice was sent.');
    }

    protected function composePayload(array $overrides = []): array
    {
        return array_merge([
            'intent' => 'send',
            'type' => 'memo',
            'subject' => 'Request for vehicles',
            'body' => '<div>Please approve two vehicles.</div>',
            'urgency' => 'normal',
            'is_confidential' => '0',
            'addressed_to_id' => $this->dirA->id,
        ], $overrides);
    }
}
