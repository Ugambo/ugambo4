<?php

namespace App\Http\Controllers\Records;

use App\Enums\DisposalStatus;
use App\Enums\RecordDisposalMethod;
use App\Http\Controllers\Controller;
use App\Models\Disposal;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Services\Records\RetentionService;
use App\Support\Letterhead;
use App\Support\RecordsAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Disposal lists: Registry proposes, the Executive Chairman approves, Registry records the destruction. */
class DisposalController extends Controller
{
    public function __construct(private RetentionService $retention) {}

    public function index(Request $request): View
    {
        abort_unless(RecordsAccess::sees($request->user()), 403);

        return view('records.disposals.index', [
            'disposals' => Disposal::with('proposer', 'decider')->withCount('files')->latest('id')->paginate(20),
            'manages' => RecordsAccess::manages($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(RecordsAccess::manages($request->user()), 403);
        $candidates = $this->retention->dueQuery(false)->with('staffRecord', 'holder')->orderBy('file_number')->get()
            ->map(fn (OfficeFile $f) => ['file' => $f, 'why' => $this->retention->cannotDestroy($f)]);

        return view('records.disposals.create', [
            'candidates' => $candidates,
            'chosen' => array_map('intval', (array) $request->query('file', [])),
            'methods' => RecordDisposalMethod::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(RecordsAccess::manages($request->user()), 403);
        $data = $request->validate([
            'file_ids' => ['required', 'array', 'min:1', 'max:500'],
            'file_ids.*' => ['integer'],
            'reason' => ['required', 'string', 'max:2000'],
            'method' => ['required', Rule::enum(RecordDisposalMethod::class)],
        ], ['file_ids.required' => 'Choose the files to destroy.']);
        $files = OfficeFile::whereIn('id', $data['file_ids'])->with('staffRecord')->get();
        $disposal = $this->retention->propose($files, $data['reason'], RecordDisposalMethod::from($data['method']), $request->user());

        return redirect()->route('records.disposals.show', $disposal)->with('status', "Disposal list {$disposal->reference} sent to the Executive Chairman for approval.");
    }

    public function show(Request $request, Disposal $disposal): View
    {
        abort_unless(RecordsAccess::sees($request->user()), 403);
        $disposal->load('files.directorate', 'proposer', 'decider', 'destroyer');

        return view('records.disposals.show', [
            'disposal' => $disposal,
            'manages' => RecordsAccess::manages($request->user()),
            'approves' => RecordsAccess::approvesDisposal($request->user()),
        ]);
    }

    public function decide(Request $request, Disposal $disposal): RedirectResponse
    {
        abort_unless(RecordsAccess::approvesDisposal($request->user()), 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->retention->decide($disposal, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return redirect()->route('records.disposals.show', $disposal)->with('status', $data['decision'] === 'approve'
            ? 'Approved. Registry will destroy the files and record it.' : 'Not approved. The files stay on record.');
    }

    public function destroyed(Request $request, Disposal $disposal): RedirectResponse
    {
        abort_unless(RecordsAccess::manages($request->user()), 403);
        $data = $request->validate([
            'destroyed_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.($disposal->decided_at?->toDateString() ?? 'today')],
            'witness_name' => ['required', 'string', 'max:150'],
        ], [], ['destroyed_on' => 'date of destruction', 'witness_name' => 'witness']);
        $this->retention->recordDestroyed($disposal, Carbon::parse($data['destroyed_on']), $data['witness_name'], $request->user());

        return redirect()->route('records.disposals.show', $disposal)->with('status', 'Destruction recorded. Print the certificate for the records.');
    }

    public function certificate(Request $request, Disposal $disposal, DocumentPdfService $pdfs): Response
    {
        abort_unless(RecordsAccess::sees($request->user()), 403);
        abort_unless(in_array($disposal->status, [DisposalStatus::Approved, DisposalStatus::Destroyed], true), 404);
        $disposal->load('files.directorate', 'proposer', 'decider', 'destroyer');

        return Pdf::loadView('pdf.disposal-certificate', [
            'd' => $disposal,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $pdfs->logoDataUri(),
            'band' => Letterhead::bandFor((string) config('eoffice.records_department', 'AGSD')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])
            ->download(str_replace('/', '-', $disposal->reference).'.pdf');
    }
}
