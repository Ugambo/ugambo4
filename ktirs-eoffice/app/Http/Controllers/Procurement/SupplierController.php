<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\ProcurementKind;
use App\Enums\SupplierStatus;
use App\Models\Attachment;
use App\Models\Supplier;
use App\Services\Procurement\SupplierService;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The suppliers register. */
class SupplierController extends Base
{
    public function __construct(private SupplierService $service) {}

    public function index(Request $request): View
    {
        abort_unless(ProcurementAccess::seesAll($request->user()), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'in:'.implode(',', array_keys(ProcurementKind::options()))],
            'status' => ['nullable', 'in:all,'.implode(',', array_keys(SupplierStatus::options()))],
        ]);
        $status = $filters['status'] ?? 'active';
        $suppliers = Supplier::query()->withCount('orders')->withSum(['orders as ordered_total' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'total')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->whereJsonContains('categories', $c))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('registration_number', 'like', "%{$t}%")
                ->orWhere('tin', 'like', "%{$t}%")))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('procurement.suppliers.index', [
            'suppliers' => $suppliers, 'filters' => ['status' => $status] + $filters, 'statuses' => SupplierStatus::options(),
            'kinds' => ProcurementKind::options(), 'officer' => ProcurementAccess::isOfficer($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(ProcurementAccess::isOfficer($request->user()), 403);

        return view('procurement.suppliers.form', ['supplier' => new Supplier, 'kinds' => ProcurementKind::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = $this->service->create($this->validated($request), $request->user(), $request->file('attachments'));

        return redirect()->route('procurement.suppliers.show', $supplier)->with('status', $supplier->name.' added to the register.');
    }

    public function show(Request $request, Supplier $supplier): View
    {
        abort_unless(ProcurementAccess::seesAll($request->user()), 403);
        $supplier->load('events.user', 'attachments', 'creator');

        return view('procurement.suppliers.show', [
            'supplier' => $supplier, 'officer' => ProcurementAccess::isOfficer($request->user()), 'manager' => ProcurementAccess::isManager($request->user()),
            'orders' => $supplier->orders()->with('request.directorate')->latest('id')->limit(50)->get(),
            'quotations' => $supplier->quotations()->with('request')->latest('id')->limit(20)->get(), 'statuses' => SupplierStatus::options(),
        ]);
    }

    public function edit(Request $request, Supplier $supplier): View
    {
        abort_unless(ProcurementAccess::isOfficer($request->user()), 403);

        return view('procurement.suppliers.form', ['supplier' => $supplier, 'kinds' => ProcurementKind::options()]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $this->service->update($supplier, $this->validated($request), $request->user(), $request->file('attachments'));

        return redirect()->route('procurement.suppliers.show', $supplier)->with('status', 'Saved.');
    }

    public function status(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(SupplierStatus::options()))], 'note' => ['required', 'string', 'max:2000']]);
        $this->service->setStatus($supplier, SupplierStatus::from($data['status']), $data['note'], $request->user());

        return back()->with('status', $supplier->name.' is now '.strtolower(SupplierStatus::from($data['status'])->label()).'.');
    }

    public function attachment(Request $request, Supplier $supplier, Attachment $attachment): Response
    {
        abort_unless(ProcurementAccess::seesAll($request->user()), 403);

        return $this->download($request, $supplier, $attachment);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'registration_number' => ['nullable', 'string', 'max:40'], 'tin' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'], 'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account' => ['nullable', 'digits_between:10,20'], 'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['in:'.implode(',', array_keys(ProcurementKind::options()))], 'notes' => ['nullable', 'string', 'max:2000'],
        ] + Attachments::rules(), ['categories.required' => 'Tick what the supplier provides.'] + Attachments::messages());
    }
}
