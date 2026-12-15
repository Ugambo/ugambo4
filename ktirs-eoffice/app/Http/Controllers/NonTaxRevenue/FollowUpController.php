<?php

namespace App\Http\Controllers\NonTaxRevenue;

use App\Enums\FollowUpKind;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Document;
use App\Models\NtrFollowUp;
use App\Models\NtrMda;
use App\Services\NonTaxRevenue\NtrService;
use App\Services\Planning\UnitPdf;
use App\Support\Attachments;
use App\Support\NtrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Following MDAs up: letters, visits and calls, reminder letters for returns not in, and the next steps due. */
class FollowUpController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private NtrService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(NtrAccess::seesAll($user), 403);
        $filters = $request->validate(['show' => ['nullable', 'in:due,pending,all'], 'kind' => ['nullable', Rule::enum(FollowUpKind::class)]]);
        $show = $filters['show'] ?? 'pending';
        $list = NtrFollowUp::with('mda.deskOfficer', 'user')
            ->when($show === 'due', fn ($q) => $q->pending()->where('follow_up_on', '<', today()->addDay()->toDateString()))
            ->when($show === 'pending', fn ($q) => $q->pending())
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($show === 'all', fn ($q) => $q->orderByDesc('happened_on'), fn ($q) => $q->orderBy('follow_up_on'))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('ntr.follow-ups.index', ['list' => $list, 'filters' => ['show' => $show] + $filters, 'kinds' => FollowUpKind::options(), 'officer' => NtrAccess::isOfficer($user)]);
    }

    public function store(Request $request, NtrMda $mda): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $data = $request->validate([
            'kind' => ['required', Rule::enum(FollowUpKind::class), Rule::notIn([FollowUpKind::Reminder->value])],
            'happened_on' => ['required', 'date', 'before_or_equal:today'], 'subject' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:5000'], 'follow_up_on' => ['nullable', 'date', 'after_or_equal:today'],
            'document_ref' => ['nullable', 'string', 'max:60'],
        ] + Attachments::rules(), ['kind.not_in' => 'Use "Send a reminder letter" for a reminder.'] + Attachments::messages());
        if ($ref = $data['document_ref'] ?? null) {
            $doc = Document::where('reference', $ref)->first();
            if (! $doc || ! $request->user()->can('view', $doc)) {
                throw ValidationException::withMessages(['document_ref' => 'No document you can open has that reference.']);
            }
            $data['document_id'] = $doc->id;
        }
        $this->service->logFollowUp($mda, $data, $request->file('attachments'), $request->user());

        return back()->with('status', 'Follow-up recorded.');
    }

    public function reminder(Request $request, NtrMda $mda): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['periods' => ['required', 'array', 'min:1'], 'periods.*' => ['string', 'regex:/^\d{4}-\d{2}$/']],
            ['periods.required' => 'Tick the returns to ask for.']);
        $letter = $this->service->reminder($mda, $data['periods'], $request->user());

        return back()->with('status', 'Reminder letter '.$letter->number.' is ready to print and send.');
    }

    public function pdf(Request $request, NtrFollowUp $followUp, UnitPdf $pdf): Response
    {
        abort_unless(NtrAccess::seesAll($request->user()) && $followUp->number, 404);

        return $pdf->reminder($followUp);
    }

    public function close(Request $request, NtrFollowUp $followUp): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['done_note' => ['nullable', 'string', 'max:300']]);
        $this->service->closeFollowUp($followUp, $data['done_note'] ?? null, $request->user());

        return back()->with('status', 'Marked done.');
    }

    public function attachment(Request $request, NtrFollowUp $followUp, Attachment $attachment): Response
    {
        abort_unless(NtrAccess::seesAll($request->user()), 403);

        return $this->download($request, $followUp, $attachment, 'non_tax_revenue');
    }
}
