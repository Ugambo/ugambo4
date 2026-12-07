<?php

namespace App\Http\Controllers\TaxAdmin;

use App\Enums\TccStatus;
use App\Http\Controllers\Controller;
use App\Models\Taxpayer;
use App\Models\TccApplication;
use App\Services\TaxAdmin\TaxAdminPdf;
use App\Services\TaxAdmin\TccService;
use App\Support\TaxAdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/** Tax clearance certificate applications, the officer's review and the manager's decision. */
class TccController extends Controller
{
    public function __construct(private TccService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAdmin(), 403);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'in:open,all,'.implode(',', array_keys(TccStatus::options()))], 'year' => ['nullable', 'integer']]);
        $status = $filters['status'] ?? 'open';
        $apps = TaxAdminAccess::scope(TccApplication::query(), $user)->with('taxpayer', 'office')
            ->when($status === 'open', fn ($q) => $q->open(), fn ($q) => $status !== 'all' ? $q->where('status', $status) : $q)
            ->when($filters['year'] ?? null, fn ($q, $y) => $q->whereBetween('received_on', ["{$y}-01-01", "{$y}-12-31"]))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('tcc_number', 'like', "%{$t}%")
                ->orWhereHas('taxpayer', fn ($tp) => $tp->where('name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%"))))
            ->orderBy('received_on')->orderBy('id')->paginate(25)->withQueryString();

        return view('tax-admin.tcc.index', [
            'apps' => $apps, 'filters' => ['status' => $status] + $filters, 'statuses' => TccStatus::options(),
            'canAdd' => TaxAdminAccess::workOffices($user)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $offices = TaxAdminAccess::workOffices($user);
        abort_if($offices->isEmpty(), 403);

        return view('tax-admin.tcc.create', [
            'offices' => $offices, 'selected' => $request->integer('taxpayer') ?: null,
            'taxpayers' => TaxAdminAccess::scope(Taxpayer::active(), $user)->orderBy('name')->limit(500)->get(['id', 'name', 'tin', 'revenue_centre_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'taxpayer_id' => ['required', 'integer', 'exists:taxpayers,id'], 'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
            'received_on' => ['required', 'date'], 'purpose' => ['nullable', 'string', 'max:200'],
        ]);
        $app = $this->service->receive($data, $request->user());

        return redirect()->route('tax-admin.tcc.show', $app)->with('status', 'Application '.$app->number.' received. The three years are filled in from the records: check them against the taxpayer\'s receipts.');
    }

    public function show(Request $request, TccApplication $tcc): View
    {
        $user = $request->user();
        abort_unless(TaxAdminAccess::canSeeOffice($user, $tcc->revenue_centre_id), 403);
        $tcc->load('taxpayer', 'office', 'years', 'creator', 'recommender', 'decider');
        $owing = $tcc->taxpayer->assessments()->standing()->withSum('collections as paid_total', 'amount')->get()->filter(fn ($a) => $a->balance() > 0);

        return view('tax-admin.tcc.show', [
            'app' => $tcc, 'canWork' => TaxAdminAccess::canWorkAt($user, $tcc->revenue_centre_id), 'isManager' => TaxAdminAccess::isManager($user),
            'owing' => $owing, 'history' => Activity::forSubject($tcc)->with('causer')->latest('id')->get(),
        ]);
    }

    public function review(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate([
            'years' => ['required', 'array', 'min:1', 'max:5'], 'years.*.year' => ['required', 'integer', 'min:2000', 'max:'.today()->year, 'distinct'],
            'years.*.income' => ['nullable', 'numeric', 'min:0'], 'years.*.tax_assessed' => ['nullable', 'numeric', 'min:0'], 'years.*.tax_paid' => ['nullable', 'numeric', 'min:0'],
            'years.*.receipts' => ['nullable', 'string', 'max:255'], 'checks' => ['nullable', 'array'], 'checks.*' => ['nullable', 'boolean'],
        ]);
        $this->service->saveReview($tcc, array_values($data['years']), $data['checks'] ?? [], $request->user());

        return back()->with('status', 'Review saved.');
    }

    public function query(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['query_note' => ['required', 'string', 'max:2000']]);
        $this->service->query($tcc, $data['query_note'], $request->user());

        return back()->with('status', 'Query recorded. Save the review again when the taxpayer answers.');
    }

    public function recommend(Request $request, TccApplication $tcc): RedirectResponse
    {
        $this->service->recommend($tcc, $request->user());

        return back()->with('status', 'Recommended to the manager.');
    }

    public function issue(Request $request, TccApplication $tcc): RedirectResponse
    {
        $this->service->issue($tcc, $request->user());

        return back()->with('status', 'Certificate '.$tcc->tcc_number.' issued.');
    }

    public function refuse(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['refusal_reason' => ['required', 'string', 'max:2000']]);
        $this->service->refuse($tcc, $data['refusal_reason'], $request->user());

        return back()->with('status', 'Application refused.');
    }

    public function certificate(Request $request, TccApplication $tcc, TaxAdminPdf $pdf): Response
    {
        abort_unless(TaxAdminAccess::canSeeOffice($request->user(), $tcc->revenue_centre_id), 403);
        abort_unless($tcc->status === TccStatus::Issued, 404);

        return $pdf->certificate($tcc);
    }
}
