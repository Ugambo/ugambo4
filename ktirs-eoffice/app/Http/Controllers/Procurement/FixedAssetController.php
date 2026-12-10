<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\AssetCondition;
use App\Enums\AssetDisposalMethod;
use App\Enums\FixedAssetCategory;
use App\Enums\FixedAssetStatus;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\FixedAsset;
use App\Models\PurchaseOrderLine;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Procurement\FixedAssetService;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The general fixed-asset register: furniture, buildings, generators, plant and office equipment. */
class FixedAssetController extends Base
{
    public function __construct(private FixedAssetService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(ProcurementAccess::seesAssets($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'directorate_id' => ['nullable', 'integer'],
            'category' => ['nullable', 'in:'.implode(',', array_keys(FixedAssetCategory::options()))],
            'condition' => ['nullable', 'in:'.implode(',', array_keys(AssetCondition::options()))],
            'status' => ['nullable', 'in:held,all,'.implode(',', array_keys(FixedAssetStatus::options()))],
        ]);
        $status = $filters['status'] ?? 'held';
        $base = ProcurementAccess::scopeAssets(FixedAsset::query(), $user)
            ->when($status === 'held', fn ($q) => $q->held())
            ->when(! in_array($status, ['held', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['condition'] ?? null, fn ($q, $c) => $q->where('condition', $c))
            ->when($filters['directorate_id'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('tag', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%")
                ->orWhere('serial_number', 'like', "%{$t}%")->orWhere('location', 'like', "%{$t}%")));

        return view('procurement.assets.index', [
            'assets' => (clone $base)->with('directorate', 'department', 'custodian')->orderBy('tag')->paginate(30)->withQueryString(),
            'count' => (clone $base)->count(), 'value' => (float) (clone $base)->sum('cost'),
            'filters' => ['status' => $status] + $filters, 'categories' => FixedAssetCategory::options(), 'conditions' => AssetCondition::options(),
            'statuses' => FixedAssetStatus::options(), 'officer' => ProcurementAccess::isOfficer($user),
            'units' => ProcurementAccess::seesAll($user) ? Directorate::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(ProcurementAccess::isOfficer($request->user()), 403);
        $line = $request->integer('order_line') ? PurchaseOrderLine::with('order.supplier', 'order.deliveries')->find($request->integer('order_line')) : null;

        return view('procurement.assets.form', $this->formData() + ['asset' => new FixedAsset([
            'name' => $line?->description, 'cost' => $line?->unit_price, 'supplier_id' => $line?->order->supplier_id, 'condition' => AssetCondition::Good,
            'acquired_on' => $line?->order->deliveries->last()?->received_on ?? $line?->order->completed_at, 'purchase_order_id' => $line?->purchase_order_id,
        ]), 'line' => $line]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + [
            'category' => ['required', 'in:'.implode(',', array_keys(FixedAssetCategory::options()))],
            'condition' => ['required', 'in:'.implode(',', array_keys(AssetCondition::options()))],
            'quantity' => ['nullable', 'integer', 'between:1,100'], 'purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'custodian_id' => ['nullable', 'integer', 'exists:users,id'], 'location' => ['nullable', 'string', 'max:255'],
        ] + Attachments::rules(), Attachments::messages());
        $assets = $this->service->register($data, $request->user(), $request->file('attachments'));

        return $assets->count() === 1
            ? redirect()->route('procurement.assets.show', $assets->first())->with('status', $assets->first()->tag.' entered in the register.')
            : redirect()->route('procurement.assets.index', ['q' => $assets->first()->name])->with('status', $assets->count().' assets entered, '.$assets->first()->tag.' to '.$assets->last()->tag.'.');
    }

    public function show(Request $request, FixedAsset $asset): View
    {
        $user = $request->user();
        abort_unless(ProcurementAccess::canSeeAsset($user, $asset), 403);
        $asset->load('directorate', 'department', 'custodian', 'supplier', 'order', 'requester', 'disposalApprover', 'creator', 'events.user', 'attachments');
        $officer = ProcurementAccess::isOfficer($user);

        return view('procurement.assets.show', $this->formData() + [
            'asset' => $asset, 'officer' => $officer, 'manager' => ProcurementAccess::isManager($user),
            'canAskDisposal' => $officer || ($asset->directorate_id && in_array($asset->directorate_id, ProcurementAccess::directorateIds($user), true)),
            'methods' => AssetDisposalMethod::options(),
        ]);
    }

    public function edit(Request $request, FixedAsset $asset): View
    {
        abort_unless(ProcurementAccess::isOfficer($request->user()), 403);

        return view('procurement.assets.form', $this->formData() + ['asset' => $asset, 'line' => null]);
    }

    public function update(Request $request, FixedAsset $asset): RedirectResponse
    {
        $this->service->update($asset, $request->validate($this->rules()), $request->user());

        return redirect()->route('procurement.assets.show', $asset)->with('status', 'Saved.');
    }

    public function transfer(Request $request, FixedAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'custodian_id' => ['nullable', 'integer', 'exists:users,id'], 'location' => ['nullable', 'string', 'max:255'], 'note' => ['required', 'string', 'max:2000'],
        ]);
        $this->service->transfer($asset, $data, $data['note'], $request->user());

        return back()->with('status', 'Move recorded.');
    }

    public function repair(Request $request, FixedAsset $asset): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:send,back,condition'], 'note' => ['nullable', 'string', 'max:2000'],
            'condition' => ['nullable', 'in:'.implode(',', array_keys(AssetCondition::options()))]]);
        $user = $request->user();
        match ($data['action']) {
            'send' => $this->service->sendForRepair($asset, $this->need($data, 'note', 'Say what is wrong and who is repairing it.'), $user),
            'back' => $this->service->backFromRepair($asset, AssetCondition::from($this->need($data, 'condition', 'Choose its condition.')), $this->need($data, 'note', 'Say what was done.'), $user),
            'condition' => $this->service->setCondition($asset, AssetCondition::from($this->need($data, 'condition', 'Choose its condition.')), $data['note'] ?? null, $user),
        };

        return back()->with('status', 'Recorded.');
    }

    public function disposal(Request $request, FixedAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:request,approve,reject'], 'reason' => ['nullable', 'string', 'max:2000'], 'note' => ['nullable', 'string', 'max:2000'],
            'disposal_method' => ['nullable', 'in:'.implode(',', array_keys(AssetDisposalMethod::options()))], 'disposed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'disposal_value' => ['nullable', 'numeric', 'min:0', 'max:10000000000'],
        ]);
        $user = $request->user();
        match ($data['action']) {
            'request' => $this->service->requestDisposal($asset, $this->need($data, 'reason', 'Say why it should be disposed of.'), $user),
            'approve' => $this->service->approveDisposal($asset, ['disposal_method' => $this->need($data, 'disposal_method', 'Choose how it was disposed of.'),
                'disposed_on' => $this->need($data, 'disposed_on', 'Enter the date.'), 'disposal_value' => $data['disposal_value'] ?? null, 'note' => $data['note'] ?? null], $user),
            'reject' => $this->service->rejectDisposal($asset, $this->need($data, 'note', 'Say why it is kept.'), $user),
        };

        return back()->with('status', ['request' => 'Disposal requested; the head of Procurement has been told.', 'approve' => 'Disposal recorded.', 'reject' => 'Disposal not approved.'][$data['action']]);
    }

    public function comment(Request $request, FixedAsset $asset): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $this->service->comment($asset, $data['body'], $request->user());

        return back()->with('status', 'Recorded.');
    }

    public function attachment(Request $request, FixedAsset $asset, Attachment $attachment): Response
    {
        abort_unless(ProcurementAccess::canSeeAsset($request->user(), $asset), 403);

        return $this->download($request, $asset, $attachment);
    }

    private function need(array $data, string $key, string $message): string
    {
        $value = trim((string) ($data[$key] ?? ''));
        if ($value === '') {
            throw ValidationException::withMessages([$key => $message]);
        }

        return $value;
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'make_model' => ['nullable', 'string', 'max:255'], 'serial_number' => ['nullable', 'string', 'max:255'],
            'acquired_on' => ['nullable', 'date', 'before_or_equal:today'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:100000000000'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'], 'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function formData(): array
    {
        return [
            'categories' => FixedAssetCategory::options(), 'conditions' => AssetCondition::options(),
            'directorates' => Directorate::orderBy('name')->get(['id', 'name']),
            'units' => Department::active()->orderBy('name')->get(['id', 'name', 'directorate_id']),
            'staff' => User::active()->orderBy('name')->get(['id', 'name', 'directorate_id']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ];
    }
}
