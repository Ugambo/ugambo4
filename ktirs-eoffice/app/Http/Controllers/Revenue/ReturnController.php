<?php

namespace App\Http\Controllers\Revenue;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\RevenueTarget;
use App\Models\Setting;
use App\Models\TaxHead;
use App\Services\DocumentPdfService;
use App\Services\Revenue\ReturnService;
use App\Support\Attachments;
use App\Support\RevenueAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Monthly collection returns: the board for a month, preparing, sending, checking and accepting them. */
class ReturnController extends Controller
{
    public function __construct(private ReturnService $returns) {}

    /** The returns board: every office in view, for one month. */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRevenue(), 403);
        $last = now()->subMonthNoOverflow();
        $period = $request->validate(['period' => ['nullable', 'date_format:Y-m']])['period'] ?? $last->format('Y-m');
        [$year, $month] = array_map('intval', explode('-', $period));

        $centres = RevenueAccess::scope(RevenueCentre::query(), $user, 'id')->active()->with('unit.head', 'directorate.head')->ordered()->get();
        $returns = RevenueReturn::where('year', $year)->where('month', $month)->whereIn('revenue_centre_id', $centres->pluck('id'))->get()->keyBy('revenue_centre_id');
        $targets = RevenueTarget::where('year', $year)->where('month', $month)->whereIn('revenue_centre_id', $centres->pluck('id'))
            ->selectRaw('revenue_centre_id, sum(amount) as total')->groupBy('revenue_centre_id')->pluck('total', 'revenue_centre_id');

        $due = RevenueReturn::dueDate($year, $month);
        $rows = $centres->map(fn (RevenueCentre $c) => [
            'centre' => $c,
            'return' => $returns[$c->id] ?? null,
            'target' => (float) ($targets[$c->id] ?? 0),
            'late' => (! isset($returns[$c->id]) || $returns[$c->id]->status->isWithOffice()) && now()->gt($due),
        ]);

        return view('revenue.index', [
            'rows' => $rows,
            'period' => $period,
            'periodLabel' => RevenueReturn::monthLabel($year, $month),
            'due' => $due,
            'waiting' => $this->returns->waitingFor($user),
            'preparable' => RevenueAccess::preparable($user),
            'months' => self::monthOptions(),
            'totals' => [
                'target' => $rows->sum('target'),
                'received' => $rows->filter(fn ($r) => $r['return']?->status->isReceived())->sum(fn ($r) => (float) $r['return']->total_collected),
                'accepted' => $rows->filter(fn ($r) => $r['return']?->status === ReturnStatus::Accepted)->sum(fn ($r) => (float) $r['return']->total_collected),
                'outstanding' => $rows->filter(fn ($r) => ! $r['return']?->status->isReceived())->count(),
            ],
        ]);
    }

    /** Opens (or creates) the office's return for a month and goes to it. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['centre' => ['required', 'integer', 'exists:revenue_centres,id'], 'period' => ['required', 'date_format:Y-m']]);
        [$year, $month] = array_map('intval', explode('-', $data['period']));
        $return = $this->returns->open(RevenueCentre::findOrFail($data['centre']), $year, $month, $request->user());

        return $return->status->isWithOffice()
            ? redirect()->route('revenue.returns.edit', $return)
            : redirect()->route('revenue.returns.show', $return)->with('status', 'This return has already been sent.');
    }

    public function show(Request $request, RevenueReturn $revenueReturn): View
    {
        $user = $request->user();
        $revenueReturn->load(['centre.unit.head', 'centre.directorate.head', 'lines.taxHead', 'steps.user', 'attachments', 'preparer', 'submitter', 'verifier', 'acceptor']);
        abort_unless(RevenueAccess::canSee($user, $revenueReturn->centre), 403);

        return view('revenue.returns.show', [
            'return' => $revenueReturn,
            'targets' => $this->targetsFor($revenueReturn),
            'can' => [
                'edit' => $revenueReturn->status->isWithOffice() && $this->returns->mayPrepare($user, $revenueReturn->centre),
                'submit' => $this->returns->maySubmit($user, $revenueReturn),
                'verify' => $this->returns->mayVerify($user, $revenueReturn),
                'query' => $this->returns->mayQuery($user, $revenueReturn),
                'accept' => $this->returns->mayAccept($user, $revenueReturn),
                'reopen' => $user->canManageRevenue() && $revenueReturn->status === ReturnStatus::Accepted,
            ],
        ]);
    }

    public function edit(Request $request, RevenueReturn $revenueReturn): View
    {
        $user = $request->user();
        $revenueReturn->load(['centre.unit.head', 'centre.directorate.head', 'lines', 'attachments']);
        abort_unless($revenueReturn->status->isWithOffice() && $this->returns->mayPrepare($user, $revenueReturn->centre), 403);

        return view('revenue.returns.edit', [
            'return' => $revenueReturn,
            'heads' => TaxHead::active()->ordered()->get()->merge(TaxHead::whereIn('id', $revenueReturn->lines->pluck('tax_head_id'))->get())->unique('id')->sortBy('sort_order')->values(),
            'lines' => $revenueReturn->lines->keyBy('tax_head_id'),
            'targets' => $this->targetsFor($revenueReturn),
            'maySubmit' => $this->returns->maySubmit($user, $revenueReturn),
        ]);
    }

    public function update(Request $request, RevenueReturn $revenueReturn): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['array'],
            'lines.*.collected' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'lines.*.banked' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'lines.*.receipts' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'intent' => ['nullable', 'in:save,submit'],
            ...Attachments::rules(),
        ], Attachments::messages(), ['lines.*.collected' => 'amount collected', 'lines.*.banked' => 'amount banked']);

        $return = $this->returns->save($revenueReturn, $data['lines'] ?? [], $data['remarks'] ?? null, $request->user(), $request->file('attachments'));
        if (($data['intent'] ?? 'save') === 'submit') {
            $this->returns->submit($return, $request->user());

            return redirect()->route('revenue.returns.show', $return)->with('status', 'Return submitted.');
        }

        return redirect()->route('revenue.returns.show', $return)->with('status', 'Return saved. It stays with your office until it is submitted.');
    }

    public function submit(Request $request, RevenueReturn $revenueReturn): RedirectResponse
    {
        $this->returns->submit($revenueReturn, $request->user());

        return back()->with('status', 'Return submitted.');
    }

    public function verify(Request $request, RevenueReturn $revenueReturn): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->returns->verify($revenueReturn, $request->user(), $note);

        return back()->with('status', 'Return verified and sent to Revenue Accounting.');
    }

    public function query(Request $request, RevenueReturn $revenueReturn): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Say what the office should correct.'])['note'];
        $this->returns->query($revenueReturn, $request->user(), $note);

        return back()->with('status', 'Return sent back to the office.');
    }

    public function accept(Request $request, RevenueReturn $revenueReturn): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->returns->accept($revenueReturn, $request->user(), $note);

        return back()->with('status', 'Return accepted.');
    }

    public function reopen(Request $request, RevenueReturn $revenueReturn): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Say why it is reopened.'])['note'];
        $this->returns->reopen($revenueReturn, $request->user(), $note);

        return back()->with('status', 'Return reopened and sent back to the office.');
    }

    public function pdf(Request $request, RevenueReturn $revenueReturn): Response
    {
        $revenueReturn->load(['centre.directorate', 'lines.taxHead', 'steps.user', 'preparer', 'submitter', 'verifier', 'acceptor']);
        abort_unless(RevenueAccess::canSee($request->user(), $revenueReturn->centre), 403);
        activity('revenue')->causedBy($request->user())->performedOn($revenueReturn)->event('download')
            ->withProperties(['reference' => $revenueReturn->reference, 'ip' => $request->ip()])->log('Printed a collection return');

        return Pdf::loadView('pdf.revenue-return', [
            'return' => $revenueReturn,
            'targets' => $this->targetsFor($revenueReturn),
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])
            ->download(str_replace('/', '-', $revenueReturn->reference).'.pdf');
    }

    public function attachment(Request $request, RevenueReturn $revenueReturn, Attachment $attachment): Response
    {
        abort_unless(RevenueAccess::canSee($request->user(), $revenueReturn->centre), 403);
        abort_unless($attachment->attachable_type === $revenueReturn->getMorphClass() && (int) $attachment->attachable_id === $revenueReturn->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('revenue')->causedBy($request->user())->performedOn($revenueReturn)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a collection return attachment');

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<int, float> tax head id => the office's target for that month */
    private function targetsFor(RevenueReturn $return): array
    {
        return RevenueTarget::where('revenue_centre_id', $return->revenue_centre_id)->where('year', $return->year)->where('month', $return->month)
            ->pluck('amount', 'tax_head_id')->map(fn ($a) => (float) $a)->all();
    }

    /** "₦1,234,567.00" */
    public static function naira(float|string|null $amount): string
    {
        return '₦'.number_format((float) $amount, 2);
    }

    /** Achievement against target, e.g. "87%"; "—" without a target. */
    public static function percent(float $actual, float $target): string
    {
        return $target > 0 ? number_format($actual / $target * 100, 0).'%' : '—';
    }

    public static function monthOptions(int $back = 23): array
    {
        $start = CarbonImmutable::now()->startOfMonth();

        return collect(range(0, $back))->mapWithKeys(fn ($i) => [$start->subMonths($i)->format('Y-m') => $start->subMonths($i)->format('F Y')])->all();
    }
}
