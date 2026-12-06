<?php

namespace App\Http\Controllers\Finance;

use App\Enums\DocumentType;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Document;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Services\Finance\BudgetService;
use App\Services\Finance\PaymentService;
use App\Support\Attachments;
use App\Support\FinanceAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Approved vouchers waiting for payment, recording payments, and the payments register. */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments, private BudgetService $budget) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeFinance(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'reversed' => ['nullable', 'boolean'],
        ]);
        $ids = FinanceAccess::directorateIds($user);
        $queue = $this->payments->queue()->when($ids !== null, fn ($c) => $c->whereIn('directorate_id', $ids))->values();

        $payments = $this->scoped(Payment::query(), $ids)->with('voucher', 'line')
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('payee_name', 'like', "%{$t}%")
                ->orWhere('transaction_reference', 'like', "%{$t}%")->orWhereHas('voucher', fn ($v) => $v->where('reference', 'like', "%{$t}%"))))
            ->when($filters['method'] ?? null, fn ($q, $m) => $q->where('method', $m))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('paid_on', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('paid_on', '<=', $d))
            ->when(! ($filters['reversed'] ?? false), fn ($q) => $q->whereNull('reversed_at'))
            ->orderByDesc('paid_on')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('finance.payments.index', [
            'queue' => $queue, 'payments' => $payments, 'filters' => $filters, 'methods' => PaymentMethod::options(),
            'canRecord' => $user->canManageFinance(),
        ]);
    }

    public function create(Request $request, Document $document): View
    {
        abort_unless($this->payments->mayRecord($request->user(), $document), 403);
        $document->load('directorate', 'creator', 'finalApprover', 'items', 'budgetLine.directorate', 'payments');

        return view('finance.payments.create', [
            'voucher' => $document,
            'outstanding' => $this->payments->outstanding($document),
            'check' => $this->budget->check($document),
            'methods' => PaymentMethod::options(),
        ]);
    }

    public function store(Request $request, Document $document): RedirectResponse
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:99999999999999'];
        $data = $request->validate([
            'paid_on' => ['required', 'date'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'source_account' => ['nullable', 'string', 'max:150'],
            'transaction_reference' => ['nullable', 'string', 'max:100'],
            'gross_amount' => ['required', 'numeric', 'min:0.01', 'max:99999999999999'],
            'wht' => $money, 'vat' => $money, 'stamp_duty' => $money, 'other_deductions' => $money,
            'note' => ['nullable', 'string', 'max:500'],
            ...Attachments::rules(),
        ], Attachments::messages(), ['gross_amount' => 'amount paid', 'wht' => 'withholding tax', 'vat' => 'VAT']);
        $payment = $this->payments->record($document, $data, $request->user(), $request->file('attachments'));

        return redirect()->route('finance.payments.show', $payment)->with('status', 'Payment '.$payment->number.' recorded.');
    }

    public function show(Request $request, Payment $payment): View
    {
        $payment->load('voucher.directorate', 'voucher.creator', 'voucher.finalApprover', 'line.directorate', 'recorder', 'reverser', 'attachments');
        $this->authorizeSee($request, $payment);

        return view('finance.payments.show', [
            'payment' => $payment,
            'canReverse' => $request->user()->canManageFinance() && ! $payment->isReversed(),
            'canClose' => $request->user()->canManageFinance() && (bool) $payment->voucher->pay_status?->isOpen(),
            'outstanding' => $this->payments->outstanding($payment->voucher),
        ]);
    }

    public function reverse(Request $request, Payment $payment): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the payment is reversed.'])['reason'];
        $this->payments->reverse($payment, $reason, $request->user());

        return back()->with('status', 'Payment reversed. The voucher is waiting for payment again.');
    }

    public function close(Request $request, Document $document): RedirectResponse
    {
        abort_unless($document->type === DocumentType::Voucher, 404);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why nothing more will be paid.'])['reason'];
        $this->payments->close($document, $reason, $request->user());

        return redirect()->route('finance.payments.index')->with('status', $document->reference.' closed for payment.');
    }

    /** A printable record of the payment, for the voucher file. */
    public function pdf(Request $request, Payment $payment): Response
    {
        $payment->load('voucher.directorate', 'voucher.finalApprover', 'line.directorate', 'recorder', 'reverser');
        $this->authorizeSee($request, $payment);
        activity('finance')->causedBy($request->user())->performedOn($payment)->event('download')
            ->withProperties(['number' => $payment->number, 'ip' => $request->ip()])->log('Printed a payment record');

        return Pdf::loadView('pdf.payment', [
            'payment' => $payment,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $payment->number).'.pdf');
    }

    public function attachment(Request $request, Payment $payment, Attachment $attachment): Response
    {
        $this->authorizeSee($request, $payment);
        abort_unless($attachment->attachable_type === $payment->getMorphClass() && (int) $attachment->attachable_id === $payment->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('finance')->causedBy($request->user())->performedOn($payment)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a payment attachment');

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeSee(Request $request, Payment $payment): void
    {
        $ids = FinanceAccess::directorateIds($request->user());
        abort_unless($ids === null || in_array((int) $payment->voucher->directorate_id, $ids, true), 403);
    }

    private function scoped(Builder $query, ?array $ids): Builder
    {
        return $ids === null ? $query : $query->whereHas('voucher', fn ($v) => $v->whereIn('directorate_id', $ids ?: [0]));
    }
}
