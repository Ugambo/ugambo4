<?php

namespace App\Http\Controllers\TaxpayerServices;

use App\Enums\RegistrationStatus;
use App\Enums\TaxpayerType;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\TinRegistration;
use App\Services\TaxpayerServices\RegistrationService;
use App\Services\TaxpayerServices\TaxpayerServicePdf;
use App\Support\TaxpayerServiceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/** TIN registration requests: received, checked, sent for a TIN, and the taxpayer added to the register. */
class RegistrationController extends Controller
{
    public function __construct(private RegistrationService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxpayerService(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', Rule::enum(TaxpayerType::class)],
            'status' => ['nullable', 'string', 'in:open,all,'.implode(',', array_keys(RegistrationStatus::options()))],
        ]);
        $status = $filters['status'] ?? 'open';
        $regs = TaxpayerServiceAccess::scope(TinRegistration::query(), $user)->with('office', 'taxOffice')
            ->when($status === 'open', fn ($q) => $q->open(), fn ($q) => $status !== 'all' ? $q->where('status', $status) : $q)
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%")
                ->orWhere('rc_number', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")))
            ->latest('received_on')->latest('id')->paginate(25)->withQueryString();

        return view('taxpayer-service.registrations.index', [
            'regs' => $regs, 'filters' => ['status' => $status] + $filters, 'statuses' => RegistrationStatus::options(), 'types' => TaxpayerType::options(),
            'canAdd' => TaxpayerServiceAccess::canRecord($user),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless(TaxpayerServiceAccess::canRecord($user), 403);

        return view('taxpayer-service.registrations.create', [
            'offices' => TaxpayerServiceAccess::workOffices($user), 'atHq' => TaxpayerServiceAccess::worksAtHq($user), 'types' => TaxpayerType::options(),
            'taxOffices' => RevenueCentre::active()->ordered()->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revenue_centre_id' => ['nullable', 'integer', 'exists:revenue_centres,id'], 'received_on' => ['required', 'date'], 'type' => ['required', Rule::enum(TaxpayerType::class)],
            'name' => ['required', 'string', 'max:255'], 'rc_number' => ['nullable', 'string', 'max:30'], 'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'], 'address' => ['required', 'string', 'max:255'], 'business_nature' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'], 'tax_office_id' => ['required', 'integer', 'exists:revenue_centres,id'],
        ]);
        $reg = $this->service->receive($data, $request->user());

        return redirect()->route('taxpayer-service.registrations.show', $reg)->with('status', 'TIN request '.$reg->number.' recorded. Tick the papers seen.');
    }

    public function show(Request $request, TinRegistration $registration): View
    {
        $user = $request->user();
        abort_unless(TaxpayerServiceAccess::canSeeOffice($user, $registration->revenue_centre_id), 403);
        $registration->load('office', 'taxOffice', 'creator', 'decider', 'taxpayer');

        return view('taxpayer-service.registrations.show', [
            'reg' => $registration, 'canWork' => TaxpayerServiceAccess::canWorkAt($user, $registration->revenue_centre_id),
            'checks' => TinRegistration::checksFor($registration->type), 'duplicates' => $registration->status->isOpen() ? $this->service->possibleDuplicates($registration) : collect(),
            'history' => Activity::forSubject($registration)->with('causer')->latest('id')->get(), 'seesTaxpayers' => $user->canSeeTaxAdmin(),
        ]);
    }

    public function checks(Request $request, TinRegistration $registration): RedirectResponse
    {
        $data = $request->validate(['checks' => ['nullable', 'array'], 'checks.*' => ['nullable', 'boolean']]);
        $this->service->saveChecks($registration, $data['checks'] ?? [], $request->user());

        return back()->with('status', 'Checks saved.');
    }

    public function query(Request $request, TinRegistration $registration): RedirectResponse
    {
        $data = $request->validate(['query_note' => ['required', 'string', 'max:2000']]);
        $this->service->query($registration, $data['query_note'], $request->user());

        return back()->with('status', 'Queried. Tell the applicant what is missing.');
    }

    public function submit(Request $request, TinRegistration $registration): RedirectResponse
    {
        $this->service->submit($registration, $request->user());

        return back()->with('status', 'Sent for a TIN.');
    }

    public function issue(Request $request, TinRegistration $registration): RedirectResponse
    {
        $data = $request->validate(['tin' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/]+$/'], 'issued_on' => ['required', 'date']]);
        $this->service->issue($registration, $data['tin'], $data['issued_on'], $request->user());

        return back()->with('status', 'TIN recorded and the taxpayer added to the register. Print the TIN notification.');
    }

    public function reject(Request $request, TinRegistration $registration): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']]);
        $this->service->reject($registration, $data['rejection_reason'], $request->user());

        return back()->with('status', 'Request rejected.');
    }

    public function slip(Request $request, TinRegistration $registration, TaxpayerServicePdf $pdf): Response
    {
        abort_unless(TaxpayerServiceAccess::canSeeOffice($request->user(), $registration->revenue_centre_id), 403);

        return $pdf->registrationSlip($registration);
    }

    public function notice(Request $request, TinRegistration $registration, TaxpayerServicePdf $pdf): Response
    {
        abort_unless(TaxpayerServiceAccess::canSeeOffice($request->user(), $registration->revenue_centre_id), 403);
        abort_unless($registration->status === RegistrationStatus::Issued, 404);

        return $pdf->tinNotice($registration);
    }
}
