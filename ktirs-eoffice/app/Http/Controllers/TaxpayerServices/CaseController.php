<?php

namespace App\Http\Controllers\TaxpayerServices;

use App\Enums\CaseStatus;
use App\Enums\ServiceCategory;
use App\Enums\ServiceChannel;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\TaxpayerServices\CaseService;
use App\Services\TaxpayerServices\TaxpayerServicePdf;
use App\Support\TaxAdminAccess;
use App\Support\TaxpayerServiceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The service desk: enquiries, complaints and requests from taxpayers. */
class CaseController extends Controller
{
    public function __construct(private CaseService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $module = $user->canSeeTaxpayerService();
        abort_unless($module || ServiceCase::where('assigned_to', $user->id)->exists(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', Rule::enum(ServiceCategory::class)], 'office' => ['nullable', 'string', 'max:10'],
            'status' => ['nullable', 'string', 'in:open,overdue,mine,all,'.implode(',', array_keys(CaseStatus::options()))],
        ]);
        $status = $filters['status'] ?? ($module ? 'open' : 'mine');
        $office = $filters['office'] ?? null;
        $cases = TaxpayerServiceAccess::scopeCases(ServiceCase::query(), $user)->with('office', 'assignee')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'mine', fn ($q) => $q->open()->where('assigned_to', $user->id))
            ->when(! in_array($status, ['open', 'overdue', 'mine', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($office === 'hq', fn ($q) => $q->whereNull('revenue_centre_id'))
            ->when($office && $office !== 'hq', fn ($q) => $q->where('revenue_centre_id', (int) $office))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('contact_name', 'like', "%{$t}%")
                ->orWhere('tin', 'like', "%{$t}%")->orWhere('contact_phone', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")))
            ->orderByRaw('case when status in (?, ?, ?) then 0 else 1 end', array_map(fn ($s) => $s->value, CaseStatus::open()))
            ->orderBy('due_on')->latest('id')->paginate(25)->withQueryString();

        return view('taxpayer-service.cases.index', [
            'cases' => $cases, 'filters' => ['status' => $status, 'office' => $office] + $filters, 'statuses' => CaseStatus::options(), 'categories' => ServiceCategory::options(),
            'module' => $module, 'canAdd' => TaxpayerServiceAccess::canRecord($user),
            'offices' => $module ? TaxpayerServiceAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']) : collect(),
            'seesHq' => TaxpayerServiceAccess::seesAll($user),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless(TaxpayerServiceAccess::canRecord($user), 403);

        return view('taxpayer-service.cases.create', [
            'offices' => TaxpayerServiceAccess::workOffices($user), 'atHq' => TaxpayerServiceAccess::worksAtHq($user),
            'channels' => ServiceChannel::options(), 'categories' => ServiceCategory::options(), 'people' => $this->people(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revenue_centre_id' => ['nullable', 'integer', 'exists:revenue_centres,id'], 'received_at' => ['required', 'date'],
            'channel' => ['required', Rule::enum(ServiceChannel::class)], 'category' => ['required', Rule::enum(ServiceCategory::class)], 'urgent' => ['nullable', 'boolean'],
            'tin' => ['nullable', 'string', 'max:30'], 'contact_name' => ['required', 'string', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:255'], 'subject' => ['required', 'string', 'max:255'], 'details' => ['required', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'], 'resolved_now' => ['nullable', 'boolean'], 'resolution' => ['nullable', 'string', 'max:5000'],
        ]);
        $case = $this->service->open($data, $request->user());

        return redirect()->route('taxpayer-service.cases.show', $case)->with('status', 'Case '.$case->number.' opened. Print the acknowledgment slip for the taxpayer if they need one.');
    }

    public function show(Request $request, ServiceCase $case): View
    {
        $user = $request->user();
        abort_unless(TaxpayerServiceAccess::canSeeCase($user, $case), 403);
        $case->load('office', 'assignee', 'creator', 'resolver', 'closer', 'taxpayer', 'notes.user');

        return view('taxpayer-service.cases.show', [
            'case' => $case, 'canHandle' => TaxpayerServiceAccess::canHandle($user, $case), 'atDesk' => TaxpayerServiceAccess::canWorkAt($user, $case->revenue_centre_id),
            'people' => $this->people(), 'module' => $user->canSeeTaxpayerService(),
            'linkTaxpayer' => $case->taxpayer && $user->canSeeTaxAdmin() && TaxAdminAccess::canSeeOffice($user, $case->taxpayer->revenue_centre_id),
            'others' => $case->taxpayer_id || $case->contact_phone ? TaxpayerServiceAccess::scopeCases(ServiceCase::query(), $user)->whereKeyNot($case->id)
                ->where(fn ($q) => $q->when($case->taxpayer_id, fn ($w) => $w->orWhere('taxpayer_id', $case->taxpayer_id))->when($case->contact_phone, fn ($w) => $w->orWhere('contact_phone', $case->contact_phone)))
                ->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    public function assign(Request $request, ServiceCase $case): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['required', 'integer', 'exists:users,id'], 'note' => ['required', 'string', 'max:2000']], ['note.required' => 'Say what they are asked to do.']);
        $this->service->assign($case, User::findOrFail($data['assigned_to']), $data['note'], $request->user());

        return back()->with('status', 'Case assigned.');
    }

    public function note(Request $request, ServiceCase $case): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:note,reply,await'], 'body' => ['required', 'string', 'max:5000']]);
        if ($data['kind'] === 'await') {
            $this->service->awaitTaxpayer($case, $data['body'], $request->user());
        } else {
            $this->service->addNote($case, $data['kind'], $data['body'], $request->user());
        }

        return back()->with('status', 'Recorded.');
    }

    public function resolve(Request $request, ServiceCase $case): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:5000']]);
        $this->service->resolve($case, $data['resolution'], $request->user());

        return back()->with('status', 'Case resolved.');
    }

    public function close(Request $request, ServiceCase $case): RedirectResponse
    {
        $data = $request->validate(['satisfaction' => ['nullable', 'integer', 'between:1,5'], 'feedback' => ['nullable', 'string', 'max:2000']]);
        $this->service->close($case, isset($data['satisfaction']) ? (int) $data['satisfaction'] : null, $data['feedback'] ?? null, $request->user());

        return back()->with('status', 'Case closed.');
    }

    public function reopen(Request $request, ServiceCase $case): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->service->reopen($case, $data['reason'], $request->user());

        return back()->with('status', 'Case reopened.');
    }

    public function slip(Request $request, ServiceCase $case, TaxpayerServicePdf $pdf): Response
    {
        abort_unless(TaxpayerServiceAccess::canSeeCase($request->user(), $case), 403);

        return $pdf->caseSlip($case);
    }

    private function people()
    {
        return User::active()->orderBy('name')->get(['id', 'name', 'designation']);
    }
}
