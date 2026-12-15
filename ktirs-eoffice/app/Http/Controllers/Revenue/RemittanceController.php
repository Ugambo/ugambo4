<?php

namespace App\Http\Controllers\Revenue;

use App\Http\Controllers\Controller;
use App\Models\RemittanceSchedule;
use App\Models\StateRemittance;
use App\Models\TaxHead;
use App\Services\Revenue\RemittancePdf;
use App\Services\Revenue\RemittanceService;
use App\Support\RemittanceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Revenue Accounting: payments into the State account, month by month, and the schedule to the Accountant-General. */
class RemittanceController extends Controller
{
    public function __construct(private RemittanceService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(RemittanceAccess::seesAll($user), 403);
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->filled('month') ? CarbonImmutable::createFromFormat('!Y-m', $request->string('month')) : today()->toImmutable()->startOfMonth()->subMonthNoOverflow();

        return view('revenue.remittances.index', [
            'month' => $month, 'monthKey' => $month->format('Y-m'),
            'remittances' => StateRemittance::with('taxHead', 'recorder')->where('year', $month->year)->where('month', $month->month)->orderBy('paid_on')->orderBy('id')->get(),
            'schedule' => RemittanceSchedule::with('preparer', 'certifier', 'sender', 'acknowledger')->firstWhere(['year' => $month->year, 'month' => $month->month]),
            'figures' => $this->service->figures($month->year, $month->month),
            'due' => RemittanceSchedule::dueDate($month->year, $month->month),
            'schedules' => RemittanceSchedule::orderByDesc('year')->orderByDesc('month')->limit(12)->get(),
            'overdue' => $this->service->overdue(),
            'heads' => TaxHead::where('is_active', true)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id'),
            'officer' => RemittanceAccess::isOfficer($user), 'certifies' => RemittanceAccess::canCertify($user), 'certifier' => RemittanceAccess::certifier(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'], 'paid_on' => ['required', 'date'], 'bank' => ['required', 'string', 'max:100'], 'account' => ['nullable', 'string', 'max:150'],
            'transaction_reference' => ['required', 'string', 'max:100'], 'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000000'],
            'tax_head_id' => ['nullable', 'exists:tax_heads,id'], 'source' => ['nullable', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:2000'],
        ]);
        [$data['year'], $data['month']] = array_map('intval', explode('-', $data['month']));
        $remittance = $this->service->record($data, $request->user());

        return redirect()->route('revenue.remittances.index', ['month' => sprintf('%04d-%02d', $remittance->year, $remittance->month)])
            ->with('status', 'Payment '.$remittance->reference.' recorded.');
    }

    public function destroy(Request $request, StateRemittance $remittance): RedirectResponse
    {
        $this->service->remove($remittance, $request->user());

        return back()->with('status', 'Payment '.$remittance->reference.' removed.');
    }

    public function prepare(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'remarks' => ['nullable', 'string', 'max:2000']]);
        [$year, $month] = array_map('intval', explode('-', $data['month']));
        $schedule = $this->service->prepare($year, $month, $data['remarks'] ?? null, $request->user());

        return back()->with('status', 'Schedule '.$schedule->reference.' for '.$schedule->periodLabel().' is ready for the Director to certify.');
    }

    public function certify(Request $request, RemittanceSchedule $schedule): RedirectResponse
    {
        $this->service->certify($schedule, $request->user());

        return back()->with('status', 'Certified. Print the schedule and send it to the Accountant-General.');
    }

    public function reopen(Request $request, RemittanceSchedule $schedule): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say what needs correcting.']);
        $this->service->reopen($schedule, $data['reason'], $request->user());

        return back()->with('status', 'Opened again for correction.');
    }

    public function sent(Request $request, RemittanceSchedule $schedule): RedirectResponse
    {
        $data = $request->validate(['sent_on' => ['required', 'date']]);
        $this->service->markSent($schedule, $data['sent_on'], $request->user());

        return back()->with('status', 'Recorded as sent to the Accountant-General.');
    }

    public function acknowledged(Request $request, RemittanceSchedule $schedule): RedirectResponse
    {
        $data = $request->validate(['acknowledged_on' => ['required', 'date'], 'acknowledgment_reference' => ['nullable', 'string', 'max:100']]);
        $this->service->acknowledge($schedule, $data['acknowledged_on'], $data['acknowledgment_reference'] ?? null, $request->user());

        return back()->with('status', 'Acknowledgment recorded.');
    }

    public function pdf(Request $request, RemittanceSchedule $schedule, RemittancePdf $pdf): Response
    {
        abort_unless(RemittanceAccess::seesAll($request->user()), 403);
        abort_if($schedule->status === 'draft', 404);

        return $pdf->schedule($schedule, $this->service->figures($schedule->year, $schedule->month),
            StateRemittance::with('taxHead')->where('year', $schedule->year)->where('month', $schedule->month)->orderBy('paid_on')->get());
    }
}
