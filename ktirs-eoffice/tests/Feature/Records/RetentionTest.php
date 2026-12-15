<?php

namespace Tests\Feature\Records;

use App\Enums\DisposalStatus;
use App\Enums\FileCategory;
use App\Enums\FileMovementAction;
use App\Enums\RecordDisposalMethod;
use App\Enums\RetentionAction;
use App\Models\Disposal;
use App\Models\OfficeFile;
use App\Models\RetentionRule;
use App\Services\Records\RetentionService;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Files\FileTestCase;

class RetentionTest extends FileTestCase
{
    /** A file closed some years ago, with its due date worked out from the rule. */
    private function closedFile(string $category, int $yearsAgo, array $attributes = []): OfficeFile
    {
        $file = $this->openFile(array_merge(['title' => ucfirst($category).' file', 'category' => $category], $attributes));
        $this->files()->close($file, $this->registry, 'Closed');
        $file->forceFill(['closed_on' => today()->subYears($yearsAgo)])->save();
        app(RetentionService::class)->setDueDate($file);

        return $file->fresh();
    }

    public function test_closing_a_file_sets_its_due_date_from_the_rule_and_reopening_clears_it(): void
    {
        $file = $this->openFile(['category' => 'administrative']);
        $this->files()->close($file, $this->registry, 'Done');
        $file->refresh();
        $this->assertSame(today()->addYears(5)->toDateString(), $file->retention_due_on->toDateString());

        $this->files()->reopen($file, $this->registry, 'More to file');
        $this->assertNull($file->fresh()->retention_due_on);
    }

    public function test_changing_a_rule_moves_the_dates_of_waiting_files_but_not_reviewed_ones(): void
    {
        $waiting = $this->closedFile('administrative', 1);
        $reviewed = $this->closedFile('administrative', 1, ['title' => 'Reviewed one']);
        $reviewed->forceFill(['reviewed_on' => today(), 'retention_due_on' => today()->addYears(2)])->save();

        $this->actingAs($this->registry)->put(route('records.retention.rules'), ['rules' => [
            'administrative' => ['retain_years' => 8, 'action' => 'review', 'notes' => 'Longer for audit'],
        ]])->assertRedirect();

        $this->assertSame(8, RetentionRule::for(FileCategory::Administrative)->retain_years);
        $this->assertSame(RetentionAction::Review, RetentionRule::for(FileCategory::Administrative)->action);
        $this->assertSame(today()->subYear()->addYears(8)->toDateString(), $waiting->fresh()->retention_due_on->toDateString());
        $this->assertSame(today()->addYears(2)->toDateString(), $reviewed->fresh()->retention_due_on->toDateString());

        // Ordinary staff cannot set rules or open the page
        $this->actingAs($this->staffA)->put(route('records.retention.rules'), ['rules' => []])->assertForbidden();
        $this->actingAs($this->staffA)->get(route('records.retention.index'))->assertForbidden();
    }

    public function test_due_files_are_listed_and_can_be_archived_or_kept_longer(): void
    {
        $due = $this->closedFile('policy', 11);
        $notYet = $this->closedFile('policy', 2, ['title' => 'Recent policy file']);
        $review = $this->closedFile('subject', 8, ['title' => 'Subject file']);

        $this->actingAs($this->registry)->get(route('records.retention.index', ['view' => 'due']))->assertOk()
            ->assertSee($due->file_number)->assertSee($review->file_number)->assertDontSee($notYet->file_number);

        $this->actingAs($this->registry)->post(route('records.retention.archive', $due), ['box' => 'B-007', 'archive_location' => 'Basement, shelf 3'])
            ->assertSessionHasNoErrors();
        $due->refresh();
        $this->assertTrue($due->isArchived());
        $this->assertSame('B-007', $due->archive_box);
        $this->assertSame(FileMovementAction::Archived, $due->movements()->reorder('id', 'desc')->first()->action);

        // An archived file is not reopened or archived again
        $this->actingAs($this->registry)->post(route('records.retention.archive', $due), ['box' => 'B-008'])->assertSessionHasErrors('box');
        $this->expectsValidation(fn () => $this->files()->reopen($due->fresh(), $this->registry, 'Again'));

        $this->actingAs($this->registry)->post(route('records.retention.keep', $review), ['years' => 3])->assertSessionHasErrors('note');
        $this->actingAs($this->registry)->post(route('records.retention.keep', $review), ['years' => 3, 'note' => 'Case still referred to'])
            ->assertSessionHasNoErrors();
        $review->refresh();
        $this->assertSame(today()->addYears(3)->toDateString(), $review->retention_due_on->toDateString());
        $this->assertNotNull($review->reviewed_on);

        session()->forget('status');
        $this->actingAs($this->registry)->get(route('records.retention.index', ['view' => 'due']))
            ->assertDontSee($due->file_number)->assertDontSee($review->file_number);
        $this->actingAs($this->staffA)->post(route('records.retention.archive', $notYet), ['box' => 'X'])->assertForbidden();
    }

    public function test_destruction_needs_the_chairmans_approval_and_ends_with_a_certificate(): void
    {
        $old = $this->closedFile('administrative', 6, ['title' => 'Cleaning contract 2019']);
        $policy = $this->closedFile('policy', 12, ['title' => 'Old policy']);
        $young = $this->closedFile('administrative', 2, ['title' => 'Young file']);

        // Kept-for-good and not-yet-due files are refused, with the reason
        $this->actingAs($this->registry)->post(route('records.disposals.store'), [
            'file_ids' => [$old->id, $policy->id, $young->id], 'reason' => 'Period run', 'method' => 'shredding',
        ])->assertSessionHasErrors('file_ids');
        $this->assertSame(0, Disposal::count());

        $this->actingAs($this->registry)->post(route('records.disposals.store'), [
            'file_ids' => [$old->id], 'reason' => 'Retention period has run; no audit or case open.', 'method' => 'shredding',
        ])->assertRedirect();
        $disposal = Disposal::sole();
        $this->assertStringContainsString('/REG/DIS/', $disposal->reference);
        $this->assertSame(DisposalStatus::Proposed, $disposal->status);
        $this->assertSame($disposal->id, $old->fresh()->disposal_id);
        $this->assertTrue($this->ec->notifications()->get()->contains(fn ($n) => str_contains($n->data['headline'] ?? '', 'proposed for destruction')));

        // Only the EC decides; Registry cannot record destruction before approval
        $this->actingAs($this->registry)->post(route('records.disposals.decide', $disposal), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->registry)->post(route('records.disposals.destroyed', $disposal), ['destroyed_on' => today()->toDateString(), 'witness_name' => 'A. Witness'])
            ->assertSessionHasErrors('destroyed_on');
        $this->actingAs($this->registry)->get(route('records.disposals.certificate', $disposal))->assertNotFound();
        $this->actingAs($this->staffA)->get(route('records.disposals.show', $disposal))->assertForbidden();

        $this->actingAs($this->ec)->get(route('records.disposals.show', $disposal))->assertOk()->assertSee('Cleaning contract 2019');
        $this->actingAs($this->ec)->post(route('records.disposals.decide', $disposal), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(DisposalStatus::Approved, $disposal->fresh()->status);

        $this->actingAs($this->registry)->post(route('records.disposals.destroyed', $disposal), ['destroyed_on' => today()->toDateString(), 'witness_name' => 'Musa Bello'])
            ->assertSessionHasNoErrors();
        $old->refresh();
        $this->assertTrue($old->isDestroyed());
        $this->assertSame(FileMovementAction::Destroyed, $old->movements()->reorder('id', 'desc')->first()->action);
        $this->assertSame(DisposalStatus::Destroyed, $disposal->fresh()->status);

        $pdf = $this->actingAs($this->registry)->get(route('records.disposals.certificate', $disposal));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        // A destroyed file cannot be reopened, lent or requested
        $this->expectsValidation(fn () => $this->files()->reopen($old->fresh(), $this->registry, 'Again'));
    }

    public function test_a_rejected_disposal_frees_the_files_and_needs_a_reason(): void
    {
        $old = $this->closedFile('administrative', 7);
        $disposal = app(RetentionService::class)->propose(collect([$old]), 'Period run', RecordDisposalMethod::Pulping, $this->registry);

        $this->actingAs($this->ec)->post(route('records.disposals.decide', $disposal), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($this->ec)->post(route('records.disposals.decide', $disposal), ['decision' => 'reject', 'note' => 'Audit query still open'])
            ->assertSessionHasNoErrors();
        $this->assertSame(DisposalStatus::Rejected, $disposal->fresh()->status);
        $this->assertNull($old->fresh()->disposal_id);
        $this->assertTrue($this->registry->notifications()->get()->contains(fn ($n) => str_contains($n->data['headline'] ?? '', 'not approved')));

        // A decided disposal is not decided again
        $this->actingAs($this->ec)->post(route('records.disposals.decide', $disposal), ['decision' => 'approve'])->assertSessionHasErrors('decision');
    }

    public function test_weekly_reminder_tells_registry_of_files_due(): void
    {
        $this->closedFile('administrative', 6);
        $this->artisan('records:reminders', ['--force' => true])->assertSuccessful();
        $this->assertTrue($this->registry->notifications()->get()->isNotEmpty());
    }

    private function expectsValidation(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected the action to be refused.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
