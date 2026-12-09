<?php

namespace App\Http\Controllers\InternalAudit;

use App\Enums\EngagementStatus;
use App\Models\AuditProgramme;
use App\Services\InternalAudit\InternalAuditPdf;
use App\Services\InternalAudit\ProgrammeService;
use App\Support\InternalAuditAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The yearly audit programme: drafted by Internal Audit, approved by the EC. */
class ProgrammeController extends Base
{
    public function __construct(private ProgrammeService $service) {}

    public function index(Request $request): View
    {
        abort_unless(InternalAuditAccess::seesAll($request->user()), 403);

        return view('internal-audit.programmes.index', [
            'programmes' => AuditProgramme::withCount(['engagements', 'engagements as done_count' => fn ($q) => $q->whereIn('status', [EngagementStatus::Reported->value, EngagementStatus::Closed->value])])
                ->orderByDesc('year')->get(),
            'manager' => InternalAuditAccess::isManager($request->user()),
            'nextYear' => max((int) AuditProgramme::max('year'), (int) now()->format('Y') - 1) + 1,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2020', 'max:2100'], 'title' => ['required', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:5000']]);
        $programme = $this->service->createProgramme($data, $request->user());

        return redirect()->route('internal-audit.programmes.show', $programme)->with('status', 'Programme drafted. Add the audits planned, then submit it to the Executive Chairman.');
    }

    public function show(Request $request, AuditProgramme $programme): View
    {
        abort_unless(InternalAuditAccess::seesAll($request->user()), 403);
        $programme->load('engagements.directorate', 'engagements.lead', 'events.user', 'approver');

        return view('internal-audit.programmes.show', [
            'programme' => $programme, 'manager' => InternalAuditAccess::isManager($request->user()), 'isEc' => $request->user()->isEc(),
            'byQuarter' => $programme->engagements->groupBy(fn ($e) => $e->quarter ? 'Quarter '.$e->quarter : 'Any time in the year'),
        ]);
    }

    public function submit(Request $request, AuditProgramme $programme): RedirectResponse
    {
        $this->service->submit($programme, $request->user());

        return back()->with('status', 'Submitted to the Executive Chairman.');
    }

    public function decide(Request $request, AuditProgramme $programme): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->decide($programme, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Programme approved.' : 'Programme returned to Internal Audit.');
    }

    public function pdf(Request $request, AuditProgramme $programme, InternalAuditPdf $pdf): Response
    {
        abort_unless(InternalAuditAccess::seesAll($request->user()), 403);

        return $pdf->programme($programme);
    }
}
