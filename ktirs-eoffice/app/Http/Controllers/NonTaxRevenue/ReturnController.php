<?php

namespace App\Http\Controllers\NonTaxRevenue;

use App\Enums\NtrReturnStatus;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Services\NonTaxRevenue\NtrService;
use App\Support\Attachments;
use App\Support\NtrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** MDAs' returns: recorded from the paper return, then accepted or queried by another officer. */
class ReturnController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private NtrService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(NtrAccess::seesAll($user), 403);
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_merge(['all'], array_keys(NtrReturnStatus::options())))],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'mda' => ['nullable', 'integer']]);
        $status = $filters['status'] ?? (NtrAccess::isOfficer($user) ? NtrReturnStatus::Received->value : 'all');
        $year = (int) ($filters['year'] ?? today()->year);
        $returns = NtrReturn::with('mda', 'recorder', 'checker')->where('year', $year)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($filters['mda'] ?? null, fn ($q, $m) => $q->where('ntr_mda_id', $m))
            ->orderByDesc('month')->orderByDesc('received_on')->paginate(30)->withQueryString();

        return view('ntr.returns.index', ['returns' => $returns, 'filters' => ['status' => $status, 'year' => $year] + $filters,
            'statuses' => NtrReturnStatus::options(), 'mdas' => NtrMda::orderBy('name')->pluck('name', 'id'), 'user' => $user]);
    }

    public function store(Request $request, NtrMda $mda): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $data = $request->validate($this->rules() + [
            'year' => ['required', 'integer', 'min:2000', 'max:'.(today()->year)], 'month' => ['required', 'integer', 'between:1,12'],
        ] + Attachments::rules(), Attachments::messages());
        $return = $this->service->recordReturn($mda, $data, $request->file('attachments'), $request->user());

        return back()->with('status', 'The return for '.$return->periodLabel().' is recorded. Another officer checks it.');
    }

    public function accept(Request $request, NtrReturn $return): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $this->service->acceptReturn($return, $request->user());

        return back()->with('status', 'Return accepted.');
    }

    public function query(Request $request, NtrReturn $return): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['query_note' => ['required', 'string', 'max:2000']]);
        $this->service->queryReturn($return, $data['query_note'], $request->user());

        return back()->with('status', 'Return queried.');
    }

    public function update(Request $request, NtrReturn $return): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $data = $request->validate($this->rules() + Attachments::rules(), Attachments::messages());
        $this->service->correctReturn($return, $data, $request->file('attachments'), $request->user());

        return back()->with('status', 'Corrected; the return is to be checked again.');
    }

    public function attachment(Request $request, NtrReturn $return, Attachment $attachment): Response
    {
        abort_unless(NtrAccess::seesAll($request->user()), 403);

        return $this->download($request, $return, $attachment, 'non_tax_revenue');
    }

    private function rules(): array
    {
        return [
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'collected' => ['required', 'numeric', 'min:0', 'max:99999999999999'], 'remitted' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
            'receipt_details' => ['nullable', 'string', 'max:300'],
        ];
    }
}
