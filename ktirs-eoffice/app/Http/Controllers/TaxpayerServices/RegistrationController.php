<?php

namespace App\Http\Controllers\TaxpayerServices;

use App\Enums\RegistrationStatus;
use App\Enums\TaxpayerType;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\RevenueCentre;
use App\Models\TinRegistration;
use App\Services\TaxpayerServices\RegistrationService;
use App\Services\TaxpayerServices\TaxpayerServicePdf;
use App\Support\Attachments;
use App\Support\TaxpayerServiceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/** Records of taxpayer registration on TMS: papers received and checked, the registration on TMS, the TIN recorded and the taxpayer added to the register. */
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
            'done_on_tms' => ['nullable', 'boolean'], 'tin' => ['exclude_unless:done_on_tms,1', 'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'registered_on' => ['exclude_unless:done_on_tms,1', 'required', 'date'],
            ...Attachments::rules('papers'),
        ], ['tin.required' => 'Give the TIN that TMS gave.'] + Attachments::messages('papers'));
        if (! empty($data['done_on_tms'])) {
            $reg = $this->service->recordDone($data, $data['tin'], $data['registered_on'], $request->user(), $request->file('papers'));

            return redirect()->route('taxpayer-service.registrations.show', $reg)->with('status', 'Registration recorded and '.$reg->name.' added to the register. Print the TIN notification.');
        }
        $reg = $this->service->receive($data, $request->user(), $request->file('papers'));

        return redirect()->route('taxpayer-service.registrations.show', $reg)->with('status', 'Registration '.$reg->number.' recorded. Tick the papers seen.');
    }

    public function show(Request $request, TinRegistration $registration): View
    {
        $user = $request->user();
        abort_unless(TaxpayerServiceAccess::canSeeOffice($user, $registration->revenue_centre_id), 403);
        $registration->load('office', 'taxOffice', 'creator', 'decider', 'taxpayer', 'attachments');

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

        return back()->with('status', 'Marked as being registered on TMS. Record the TIN once TMS gives it.');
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

        return back()->with('status', 'Registration closed.');
    }

    public function papers(Request $request, TinRegistration $registration): RedirectResponse
    {
        $request->validate(['papers' => ['required', 'array', 'max:'.Attachments::MAX_FILES], 'papers.*' => Attachments::rules('papers')['papers.*']], Attachments::messages('papers'));
        $this->service->addPapers($registration, $request->file('papers'), $request->user());

        return back()->with('status', 'Papers added.');
    }

    public function attachment(Request $request, TinRegistration $registration, Attachment $attachment): Response
    {
        abort_unless(TaxpayerServiceAccess::canSeeOffice($request->user(), $registration->revenue_centre_id), 403);
        abort_unless($attachment->attachable_type === $registration->getMorphClass() && (int) $attachment->attachable_id === $registration->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('taxpayer_service')->causedBy($request->user())->performedOn($registration)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$registration->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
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
