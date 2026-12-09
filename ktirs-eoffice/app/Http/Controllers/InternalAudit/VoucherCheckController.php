<?php

namespace App\Http\Controllers\InternalAudit;

use App\Models\VoucherAuditCheck;
use App\Services\InternalAudit\VoucherCheckService;
use App\Support\InternalAuditAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Approved payment vouchers waiting for Internal Audit's check before payment. */
class VoucherCheckController extends Base
{
    public function __construct(private VoucherCheckService $service) {}

    public function index(Request $request): View
    {
        abort_unless(InternalAuditAccess::seesAll($request->user()), 403);

        return view('internal-audit.vouchers.index', [
            'waiting' => $this->service->waiting(), 'enabled' => VoucherCheckService::enabled(),
            'auditor' => InternalAuditAccess::isAuditor($request->user()),
            'recent' => VoucherAuditCheck::where('status', 'passed')->with('voucher.directorate', 'checker')->latest('checked_at')->limit(20)->get(),
        ]);
    }

    public function pass(Request $request, VoucherAuditCheck $check): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $this->service->pass($check, $data['note'] ?? null, $request->user());

        return back()->with('status', $check->voucher->reference.' passed for payment. Finance has been told.');
    }

    public function query(Request $request, VoucherAuditCheck $check): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:255'], 'details' => ['required', 'string', 'max:10000']]);
        $this->service->query($check, $data['subject'], $data['details'], $request->user());

        return back()->with('status', $check->voucher->reference.' held. An audit query has gone to the department that raised it.');
    }
}
