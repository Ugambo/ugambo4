<?php

namespace Tests\Feature\Files;

use App\Enums\FileMovementAction;
use App\Enums\FileRequestStatus;
use App\Models\FileRequest;
use App\Notifications\OfficeNotice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

class FileRequestTest extends FileTestCase
{
    public function test_request_approve_and_return(): void
    {
        Notification::fake();
        $file = $this->openFile(['classification' => 'restricted']);
        $until = today()->addDays(5)->toDateString();

        $this->actingAs($this->staffB)->post(route('files.request', $file), ['needed_until' => $until])->assertSessionHasErrors('reason');
        $this->actingAs($this->staffB)->post(route('files.request', $file), ['reason' => 'Audit query', 'needed_until' => today()->addDays(120)->toDateString()])
            ->assertSessionHasErrors('needed_until');
        $this->actingAs($this->staffB)->post(route('files.request', $file), ['reason' => 'To answer an audit query', 'needed_until' => $until])->assertSessionHasNoErrors();
        $this->actingAs($this->staffB)->post(route('files.request', $file), ['reason' => 'Again', 'needed_until' => $until])->assertSessionHasErrors('reason');

        $request = FileRequest::sole();
        $this->assertSame(FileRequestStatus::Pending, $request->status);
        Notification::assertSentTo($this->registry, OfficeNotice::class, fn ($n) => $n->headline === 'File requested');
        $this->actingAs($this->registry)->get(route('files.show', $file))->assertSee('To answer an audit query')->assertSee('Approve and issue');
        $this->actingAs($this->registry)->get(route('dashboard'))->assertSee('Requests for you to decide');

        // Only the custodian (or Registry) decides
        $this->actingAs($this->staffA)->post(route('files.requests.decide', [$file, $request]), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->registry)->post(route('files.requests.decide', [$file, $request]), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $file->refresh();
        $this->assertSame($this->staffB->id, $file->holder_id);
        $this->assertSame($until, $file->due_back_on->toDateString());
        $this->assertSame(FileRequestStatus::Issued, $request->fresh()->status);
        Notification::assertSentTo($this->staffB, OfficeNotice::class, fn ($n) => $n->headline === 'File issued to you');
        $this->actingAs($this->staffB)->get(route('files.show', $file))->assertSee('I have returned the file')->assertDontSee('not open to you');
        $this->actingAs($this->staffB)->get(route('dashboard'))->assertSee($file->file_number);

        // While it is out, it cannot be issued to someone else
        $this->actingAs($this->staffA2)->post(route('files.request', $file), ['reason' => 'Need it too', 'needed_until' => $until])->assertSessionHasNoErrors();
        $second = FileRequest::latest('id')->first();
        $this->actingAs($this->registry)->post(route('files.requests.decide', [$file, $second]), ['decision' => 'approve'])->assertSessionHasErrors('file');
        $this->actingAs($this->registry)->post(route('files.issue', $file), ['to_user_id' => $this->staffA2->id, 'due_back_on' => $until])->assertSessionHasErrors('file');

        // The holder hands it back; the custodian is told
        $this->actingAs($this->staffA)->post(route('files.return', $file))->assertForbidden();
        $this->actingAs($this->staffB)->post(route('files.return', $file), ['note' => 'Done'])->assertSessionHasNoErrors();
        $file->refresh();
        $this->assertNull($file->holder_id);
        $this->assertNull($file->due_back_on);
        $this->assertSame(FileRequestStatus::Returned, $request->fresh()->status);
        $this->assertNotNull($request->fresh()->returned_at);
        Notification::assertSentTo($this->registry, OfficeNotice::class, fn ($n) => $n->headline === 'File returned');

        // Now the second request can be issued
        $this->actingAs($this->registry)->post(route('files.requests.decide', [$file, $second]), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame($this->staffA2->id, $file->fresh()->holder_id);

        $this->assertSame(
            ['opened', 'requested', 'issued', 'requested', 'returned', 'issued'],
            $file->movements()->pluck('action')->map->value->all()
        );
        $this->assertSame($this->staffB->id, $file->movements()->where('action', 'returned')->sole()->from_user_id);
    }

    public function test_decline_needs_a_reason_and_requests_can_be_cancelled(): void
    {
        Notification::fake();
        $file = $this->openFile();
        $this->files()->request($file, $this->staffB, 'Reference', today()->addDay());
        $request = FileRequest::sole();

        $this->actingAs($this->registry)->post(route('files.requests.decide', [$file, $request]), ['decision' => 'decline'])->assertSessionHasErrors('note');
        $this->actingAs($this->registry)->post(route('files.requests.decide', [$file, $request]), ['decision' => 'decline', 'note' => 'The file is with the auditors'])->assertSessionHasNoErrors();
        $this->assertSame(FileRequestStatus::Declined, $request->fresh()->status);
        Notification::assertSentTo($this->staffB, OfficeNotice::class, fn ($n) => $n->headline === 'File request declined');
        $this->actingAs($this->registry)->post(route('files.requests.decide', [$file, $request]), ['decision' => 'approve'])->assertSessionHasErrors('request');

        $this->files()->request($file, $this->staffB, 'Again', today()->addDay());
        $again = FileRequest::latest('id')->first();
        $this->actingAs($this->staffA)->post(route('files.requests.cancel', [$file, $again]))->assertForbidden();
        $this->actingAs($this->staffB)->post(route('files.requests.cancel', [$file, $again]))->assertSessionHasNoErrors();
        $this->assertSame(FileRequestStatus::Cancelled, $again->fresh()->status);

        // The custodian does not request their own file
        $this->actingAs($this->registry)->post(route('files.request', $file), ['reason' => 'x', 'needed_until' => today()->toDateString()])->assertForbidden();
        // Confidential files cannot be asked for by people who cannot see them
        $sealed = $this->openFile(['classification' => 'confidential', 'custodian_id' => $this->dirA->id]);
        $this->actingAs($this->staffB)->post(route('files.request', $sealed), ['reason' => 'x', 'needed_until' => today()->toDateString()])->assertForbidden();
    }

    public function test_custodian_issues_directly_and_receives_back(): void
    {
        Notification::fake();
        $file = $this->openFile(['custodian_id' => $this->staffA->id]);

        $this->actingAs($this->staffB)->post(route('files.issue', $file), ['to_user_id' => $this->staffA2->id, 'due_back_on' => today()->toDateString()])->assertForbidden();
        $this->actingAs($this->staffA)->post(route('files.issue', $file), ['to_user_id' => $this->staffA->id, 'due_back_on' => today()->toDateString()])->assertSessionHasErrors('to_user_id');
        $this->actingAs($this->staffA)->post(route('files.issue', $file), ['to_user_id' => $this->dirA->id, 'due_back_on' => today()->addDays(2)->toDateString(), 'note' => 'For the meeting'])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->dirA->id, $file->fresh()->holder_id);

        $this->actingAs($this->staffA)->post(route('files.return', $file))->assertSessionHasNoErrors();
        $this->assertNull($file->fresh()->holder_id);
        $returned = $file->movements()->reorder('id', 'desc')->first();
        $this->assertSame(FileMovementAction::Returned, $returned->action);
        $this->assertSame($this->staffA->id, $returned->by_user_id);
        Notification::assertNotSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->headline === 'File returned');
    }

    public function test_overdue_files_are_chased(): void
    {
        Notification::fake();
        $file = $this->openFile();
        $this->files()->issue($file, $this->staffB, today()->addDays(2), null, $this->registry);

        $this->artisan('files:overdue-reminders')->assertSuccessful();
        Notification::assertNotSentTo($this->staffB, OfficeNotice::class, fn ($n) => $n->headline === 'Please return a file');

        Carbon::setTestNow(now()->addDays(3));
        $this->assertTrue($file->fresh()->isOverdue());
        $this->artisan('files:overdue-reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffB, OfficeNotice::class, fn ($n) => $n->headline === 'Please return a file');
        Notification::assertSentTo($this->registry, OfficeNotice::class, fn ($n) => $n->headline === 'File not yet returned');
        $this->actingAs($this->registry)->get(route('files.index', ['where' => 'overdue']))->assertSee($file->file_number);
        Carbon::setTestNow();
    }
}
