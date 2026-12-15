<?php

namespace App\Http\Controllers\Ict;

use App\Enums\AssetCategory;
use App\Enums\AssetStatus;
use App\Enums\DisposalMethod;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\IctAsset;
use App\Models\User;
use App\Services\Ict\AssetService;
use App\Services\Ict\IctPdf;
use App\Support\IctAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The ICT asset register, and each member of staff's own equipment. */
class AssetController extends Controller
{
    public function __construct(private AssetService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeIctRegister(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', Rule::enum(AssetCategory::class)],
            'status' => ['nullable', 'string', 'in:active,all,'.implode(',', array_keys(AssetStatus::options()))], 'directorate' => ['nullable', 'integer'],
        ]);
        $status = $filters['status'] ?? 'active';
        $assets = IctAccess::scopeAssets(IctAsset::query(), $user)->with('holder', 'department', 'directorate')
            ->when($status === 'active', fn ($q) => $q->active())
            ->when(! in_array($status, ['active', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['directorate'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('tag', 'like', "%{$t}%")->orWhere('serial_number', 'like', "%{$t}%")
                ->orWhere('make', 'like', "%{$t}%")->orWhere('model', 'like', "%{$t}%")->orWhere('location', 'like', "%{$t}%")
                ->orWhereHas('holder', fn ($h) => $h->where('name', 'like', "%{$t}%")->orWhere('staff_id', 'like', "%{$t}%"))))
            ->orderBy('tag')->paginate(30)->withQueryString();

        return view('ict.assets.index', [
            'assets' => $assets, 'filters' => ['status' => $status] + $filters, 'statuses' => AssetStatus::options(), 'categories' => AssetCategory::options(),
            'directorates' => Directorate::orderBy('name')->get(['id', 'name']), 'officer' => IctAccess::isOfficer($user),
        ]);
    }

    /** "My equipment": what is issued to the signed-in member of staff. */
    public function mine(Request $request): View
    {
        $user = $request->user();

        return view('ict.assets.mine', [
            'assets' => IctAsset::active()->where('assigned_to', $user->id)->with('department', 'directorate')->orderBy('tag')->get(),
            'register' => $user->canSeeIctRegister(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(IctAccess::isOfficer($request->user()), 403);

        return view('ict.assets.form', ['asset' => new IctAsset, 'categories' => AssetCategory::options()] + $this->places());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + [
            'tag' => ['nullable', 'string', 'max:60'], 'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'], 'location' => ['nullable', 'string', 'max:255'],
        ]);
        $asset = $this->service->register($data, $request->user());

        return redirect()->route('ict.assets.show', $asset)->with('status', $asset->tag.' added to the register.');
    }

    public function show(Request $request, IctAsset $asset): View
    {
        $user = $request->user();
        abort_unless(IctAccess::canSeeAsset($user, $asset), 403);
        $asset->load('holder', 'department', 'directorate', 'creator', 'disposer', 'disposalRequester', 'disposalApprover', 'movements.user', 'movements.fromUser', 'movements.toUser', 'movements.department', 'movements.directorate');

        return view('ict.assets.show', [
            'asset' => $asset, 'officer' => IctAccess::isOfficer($user), 'manager' => IctAccess::isManager($user), 'approver' => IctAccess::approvesDisposal($user), 'disposalApprover' => IctAccess::disposalApprover(), 'register' => $user->canSeeIctRegister(),
            'tickets' => $asset->tickets()->with('requester')->limit(15)->get(), 'methods' => DisposalMethod::options(),
        ] + (IctAccess::isOfficer($user) ? $this->places() : []));
    }

    public function edit(Request $request, IctAsset $asset): View
    {
        abort_unless(IctAccess::isOfficer($request->user()), 403);

        return view('ict.assets.form', ['asset' => $asset, 'categories' => AssetCategory::options()]);
    }

    public function update(Request $request, IctAsset $asset): RedirectResponse
    {
        $this->service->update($asset, $request->validate($this->rules()), $request->user());

        return redirect()->route('ict.assets.show', $asset)->with('status', 'Saved.');
    }

    public function assign(Request $request, IctAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location' => ['nullable', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->assign($asset, User::findOrFail($data['assigned_to']), $data, $request->user());

        return back()->with('status', 'Issued. Print the handover form for them to sign.');
    }

    public function move(Request $request, IctAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location' => ['nullable', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->move($asset, $data, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Moved.');
    }

    /** Return to store, send for repair, back from repair, or mark faulty. */
    public function action(Request $request, IctAsset $asset): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:return,repair,repaired,faulty'], 'note' => ['nullable', 'required_unless:action,return', 'string', 'max:1000']],
            ['note.required_unless' => 'Say what is wrong or where it went.']);
        $user = $request->user();
        match ($data['action']) {
            'return' => $this->service->returnToStore($asset, $data['note'] ?? null, $user),
            'repair' => $this->service->sendForRepair($asset, $data['note'], $user),
            'repaired' => $this->service->backFromRepair($asset, $data['note'], $user),
            'faulty' => $this->service->markFaulty($asset, $data['note'], $user),
        };

        return back()->with('status', 'Recorded.');
    }

    public function proposeDisposal(Request $request, IctAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'proposed_method' => ['required', Rule::enum(DisposalMethod::class)], 'reason' => ['required', 'string', 'max:2000'],
        ], ['reason.required' => 'Say why it should be disposed of.']);
        $this->service->proposeDisposal($asset, $data['proposed_method'], $data['reason'], $request->user());

        return back()->with('status', $asset->fresh()->disposalApproved() ? 'Disposal approved: record it once it is done.' : 'Disposal proposed; the approver has been told.');
    }

    public function decideDisposal(Request $request, IctAsset $asset): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,refuse'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->decideDisposal($asset, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Disposal approved.' : 'Kept on the register.');
    }

    public function dispose(Request $request, IctAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::enum(DisposalMethod::class)], 'disposed_on' => ['required', 'date'], 'disposal_note' => ['required', 'string', 'max:2000'],
        ], ['disposal_note.required' => 'Say how it went: buyer and proceeds, or the certificate of destruction.']);
        $this->service->dispose($asset, $data['method'], $data['disposed_on'], $data['disposal_note'], $request->user());

        return back()->with('status', $asset->tag.' disposed of.');
    }

    public function handover(Request $request, IctAsset $asset, IctPdf $pdf): Response
    {
        $user = $request->user();
        abort_unless(IctAccess::isOfficer($user) || $asset->assigned_to === $user->id, 403);
        abort_unless($asset->assigned_to && $asset->status->isActive(), 404);

        return $pdf->handover($asset);
    }

    private function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(AssetCategory::class)], 'make' => ['required', 'string', 'max:100'], 'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:255'], 'acquired_on' => ['nullable', 'date', 'before_or_equal:today'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'supplier' => ['nullable', 'string', 'max:255'], 'purchase_ref' => ['nullable', 'string', 'max:100'],
            'warranty_until' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** Choices for where an item goes: people, departments and units. */
    private function places(): array
    {
        return [
            'people' => User::active()->orderBy('name')->get(['id', 'name', 'staff_id']),
            'directorates' => Directorate::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Department::where('is_active', true)->with('directorate:id,abbreviation')->orderBy('name')->get(['id', 'name', 'directorate_id']),
        ];
    }
}
