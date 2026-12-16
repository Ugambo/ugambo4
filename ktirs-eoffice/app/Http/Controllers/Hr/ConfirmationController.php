<?php

namespace App\Http\Controllers\Hr;

use App\Enums\ConfirmationStatus;
use App\Http\Controllers\Controller;
use App\Models\Confirmation;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Services\Hr\ConfirmationService;
use App\Support\ConfirmationAccess;
use App\Support\HrAccess;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Confirmation of appointment: HR's due list, the head's report, HR's recommendation, the decision and the letter. */
class ConfirmationController extends Controller
{
    public function __construct(private ConfirmationService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(ConfirmationAccess::seesMenu($user), 403);
        $filters = $request->validate(['status' => ['nullable', 'in:open,mine,decided,all'], 'q' => ['nullable', 'string', 'max:100']]);
        $hr = ConfirmationAccess::isHr($user);
        $status = $filters['status'] ?? (ConfirmationAccess::seesAll($user) ? 'open' : 'mine');
        $records = ConfirmationAccess::scope(Confirmation::query(), $user)->with('staff.directorate', 'reporter')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'mine', fn ($q) => $q->where(fn ($w) => $w->where(fn ($r) => $r->where('reporter_id', $user->id)->where('status', ConfirmationStatus::ReportRequested->value))
                ->when(ConfirmationAccess::isApprover($user), fn ($a) => $a->orWhere('status', ConfirmationStatus::Recommended->value))
                ->when($hr, fn ($h) => $h->orWhereIn('status', [ConfirmationStatus::Reported->value, ConfirmationStatus::Due->value]))))
            ->when($status === 'decided', fn ($q) => $q->where('status', ConfirmationStatus::Decided->value))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")
                ->orWhereHas('staff', fn ($s) => $s->search($t))))
            ->orderByRaw('case status when ? then 0 when ? then 1 when ? then 2 when ? then 3 else 4 end', ['recommended', 'reported', 'report_requested', 'due'])
            ->orderBy('due_on')->latest('id')->paginate(25)->withQueryString();

        return view('hr.confirmations.index', [
            'records' => $records, 'filters' => ['status' => $status] + $filters, 'hr' => $hr,
            'due' => $hr ? $this->service->dueQuery()->with('directorate', 'department')->orderBy('date_of_first_appointment')->limit(100)->get() : collect(),
            'approverTitle' => ConfirmationAccess::approverTitle(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['staff_record_id' => ['required', 'integer', 'exists:staff_records,id'], 'reporter_id' => ['nullable', 'integer', 'exists:users,id']]);
        $c = $this->service->open(StaffRecord::findOrFail($data['staff_record_id']), $data['reporter_id'] ?? null, $request->user());

        return redirect()->route('hr.confirmations.show', $c)->with('status', 'Confirmation opened. '.$c->reporter?->name.' has been asked for the report.');
    }

    public function openAll(Request $request): RedirectResponse
    {
        [$opened, $skipped] = $this->service->openAllDue($request->user());

        return back()->with('status', $opened.' confirmation(s) opened and the heads asked for their reports.'
            .($skipped ? ' '.$skipped.' officer(s) have no head on record: open theirs one by one, naming who reports.' : ''));
    }

    public function show(Request $request, Confirmation $confirmation): View
    {
        $user = $request->user();
        $confirmation->load('staff.directorate', 'staff.department', 'reporter', 'recommender', 'decider', 'events.user');
        abort_unless(ConfirmationAccess::canSee($user, $confirmation), 403);
        $seesReport = ConfirmationAccess::seesReport($user, $confirmation);

        return view('hr.confirmations.show', [
            'c' => $confirmation, 'hr' => ConfirmationAccess::isHr($user), 'approver' => ConfirmationAccess::isApprover($user) && $confirmation->staff?->user_id !== $user->id,
            'canReport' => ConfirmationAccess::canReport($user, $confirmation), 'seesReport' => $seesReport,
            'evidence' => $seesReport ? $this->service->evidence($confirmation) : null, 'approverTitle' => ConfirmationAccess::approverTitle(),
            'extendMonths' => (int) Setting::get('hr_confirmation_extension_months', 6),
            'heads' => ConfirmationAccess::isHr($user) && in_array($confirmation->status, [ConfirmationStatus::Due, ConfirmationStatus::ReportRequested], true)
                ? User::active()->where('id', '!=', $confirmation->staff?->user_id)->with('directorate')->orderBy('name')->get()
                    ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'detail' => trim(($u->designation ?? '').' · '.($u->directorate?->name ?? ''), ' ·')])->all() : [],
            'suggestedHead' => $confirmation->staff ? HrAccess::immediateHead($confirmation->staff) : null,
        ]);
    }

    public function requestReport(Request $request, Confirmation $confirmation): RedirectResponse
    {
        $data = $request->validate(['reporter_id' => ['nullable', 'integer', 'exists:users,id']]);
        $this->service->requestReport($confirmation, $data['reporter_id'] ?? null, $request->user());

        return back()->with('status', 'The head has been asked for the report.');
    }

    public function report(Request $request, Confirmation $confirmation): RedirectResponse
    {
        $data = $request->validate([
            'scores' => ['required', 'array'], 'scores.*' => ['required', 'integer', 'between:1,5'],
            'report' => ['required', 'string', 'max:5000'], 'head_recommendation' => ['required', Rule::in(array_keys(Confirmation::OUTCOMES))],
        ]);
        $this->service->report($confirmation, $data, $request->user());

        return back()->with('status', 'Report sent to Human Capital Management.');
    }

    public function recommend(Request $request, Confirmation $confirmation): RedirectResponse
    {
        $data = $request->validate([
            'hr_recommendation' => ['required', Rule::in(array_keys(Confirmation::OUTCOMES))], 'hr_note' => ['nullable', 'string', 'max:3000'],
            'extend_months' => ['nullable', 'integer', 'between:1,24'],
        ]);
        $this->service->recommend($confirmation, $data, $request->user());

        return back()->with('status', 'Recommendation sent to '.ConfirmationAccess::approverTitle().'.');
    }

    public function decide(Request $request, Confirmation $confirmation): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_keys(Confirmation::OUTCOMES))], 'decision_note' => ['nullable', 'string', 'max:3000'],
            'effective_on' => ['nullable', 'date'], 'extend_months' => ['nullable', 'integer', 'between:1,24'],
        ]);
        $next = $this->service->decide($confirmation, $data, $request->user());

        return back()->with('status', 'Decision recorded. The officer, HR and the head have been told.'.($next ? ' A new confirmation, '.$next->number.', falls due on '.$next->due_on->format('j M Y').'.' : ''));
    }

    public function cancel(Request $request, Confirmation $confirmation): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->cancel($confirmation, $data['reason'], $request->user());

        return back()->with('status', 'Confirmation cancelled.');
    }

    public function letter(Request $request, Confirmation $confirmation, DocumentPdfService $pdfs): Response
    {
        abort_unless(ConfirmationAccess::canSee($request->user(), $confirmation) && $confirmation->decision, 403);
        $confirmation->loadMissing('staff.directorate', 'staff.department', 'decider');
        activity('confirmation')->causedBy($request->user())->performedOn($confirmation)->event('letter')
            ->withProperties(['number' => $confirmation->number, 'ip' => $request->ip()])->log('Printed the confirmation letter '.$confirmation->number);

        return Pdf::loadView('pdf.confirmation-letter', [
            'c' => $confirmation, 'signer' => HrAccess::head(), 'approverTitle' => ConfirmationAccess::approverTitle(),
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $pdfs->logoDataUri(), 'band' => Letterhead::bandFor((string) config('eoffice.hr_department', 'HCMD')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $confirmation->number).'.pdf');
    }
}
