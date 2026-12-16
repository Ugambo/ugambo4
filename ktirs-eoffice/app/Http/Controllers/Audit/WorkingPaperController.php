<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\AuditCase;
use App\Models\AuditEngagement;
use App\Models\WorkingPaper;
use App\Services\Audit\WorkingPaperService;
use App\Support\Attachments;
use App\Support\WorkingPaperAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Working papers on internal audits and tax audit cases: added from the audit's page, each with its own page to review. */
class WorkingPaperController extends Controller
{
    public function __construct(private WorkingPaperService $service) {}

    public function storeForEngagement(Request $request, AuditEngagement $engagement): RedirectResponse
    {
        return $this->store($request, $engagement);
    }

    public function storeForCase(Request $request, AuditCase $case): RedirectResponse
    {
        return $this->store($request, $case);
    }

    public function show(Request $request, WorkingPaper $paper): View
    {
        $user = $request->user();
        $paper->load('workable', 'preparer', 'reviewer', 'attachments');
        abort_unless($paper->workable && WorkingPaperAccess::canSee($user, $paper->workable), 403);

        return view('working-papers.show', [
            'paper' => $paper, 'owner' => $paper->workable, 'canEdit' => WorkingPaperAccess::canEdit($user, $paper),
            'canReview' => WorkingPaperAccess::canReview($user, $paper),
        ]);
    }

    public function update(Request $request, WorkingPaper $paper): RedirectResponse
    {
        $this->service->update($paper, $this->validated($request), $request->file('attachments'), $request->user());

        return back()->with('status', 'Working paper saved.');
    }

    public function submit(Request $request, WorkingPaper $paper): RedirectResponse
    {
        $this->service->submit($paper, $request->user());

        return back()->with('status', 'Sent for review. The lead and the managers have been told.');
    }

    public function review(Request $request, WorkingPaper $paper): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:reviewed,returned'], 'review_note' => ['nullable', 'string', 'max:5000']]);
        $this->service->review($paper, $data['decision'] === 'reviewed', $data['review_note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'reviewed' ? 'Paper reviewed and locked.' : 'Paper returned to the preparer.');
    }

    public function attachment(Request $request, WorkingPaper $paper, Attachment $attachment): Response
    {
        $paper->loadMissing('workable');
        abort_unless($paper->workable && WorkingPaperAccess::canSee($request->user(), $paper->workable), 403);
        abort_unless($attachment->attachable_type === $paper->getMorphClass() && (int) $attachment->attachable_id === $paper->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity($paper->isInternal() ? 'internal_audit' : 'tax_audit')->causedBy($request->user())->performedOn($paper)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a schedule from working paper '.$paper->fullReference());

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function store(Request $request, AuditEngagement|AuditCase $owner): RedirectResponse
    {
        $paper = $this->service->create($owner, $this->validated($request), $request->file('attachments'), $request->user());

        return redirect()->route('working-papers.show', $paper)->with('status', 'Working paper '.$paper->reference.' started. Send it for review once the conclusion is written.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'], 'objective' => ['nullable', 'string', 'max:5000'],
            'work_done' => ['required', 'string', 'max:20000'], 'results' => ['nullable', 'string', 'max:20000'], 'conclusion' => ['nullable', 'string', 'max:5000'],
        ] + Attachments::rules(), Attachments::messages());
    }
}
