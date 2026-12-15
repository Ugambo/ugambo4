<?php

namespace App\Http\Controllers\NonTaxRevenue;

use App\Enums\FollowUpKind;
use App\Enums\MdaKind;
use App\Http\Controllers\Controller;
use App\Models\NtrMda;
use App\Services\NonTaxRevenue\NtrService;
use App\Support\NtrAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The register of MDAs that collect non-tax revenue for the State. */
class MdaController extends Controller
{
    public function __construct(private NtrService $service) {}

    public function index(Request $request): View
    {
        abort_unless(NtrAccess::seesAll($request->user()), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::enum(MdaKind::class)],
            'show' => ['nullable', 'in:active,behind,inactive,all'], 'officer' => ['nullable', 'integer'],
        ]);
        $show = $filters['show'] ?? 'active';
        $mdas = NtrMda::with('deskOfficer', 'returns')
            ->when($show === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->when($show !== 'all', fn ($w) => $w->where('is_active', true)))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['officer'] ?? null, fn ($q, $o) => $q->where('desk_officer_id', $o))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('abbreviation', 'like', "%{$t}%")->orWhere('revenue_items', 'like', "%{$t}%")))
            ->orderBy('name')->get();
        $outstanding = $mdas->mapWithKeys(fn (NtrMda $m) => [$m->id => $m->outstandingPeriods()]);
        if ($show === 'behind') {
            $mdas = $mdas->filter(fn ($m) => $outstanding[$m->id] !== [])->values();
        }

        return view('ntr.mdas.index', ['mdas' => $mdas, 'outstanding' => $outstanding, 'filters' => ['show' => $show] + $filters,
            'kinds' => MdaKind::options(), 'officers' => NtrAccess::officers(), 'officer' => NtrAccess::isOfficer($request->user())]);
    }

    public function create(Request $request): View
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);

        return view('ntr.mdas.form', ['mda' => new NtrMda(['frequency' => 'monthly', 'is_active' => true, 'returns_from' => today()->startOfYear()]),
            'kinds' => MdaKind::options(), 'officers' => NtrAccess::officers()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $mda = $this->service->saveMda(null, $this->validated($request, null), $request->user());

        return redirect()->route('ntr.mdas.show', $mda)->with('status', $mda->name.' is on the register.');
    }

    public function show(Request $request, NtrMda $mda): View
    {
        abort_unless(NtrAccess::seesAll($request->user()), 403);
        $mda->load('deskOfficer', 'returns.recorder', 'returns.checker', 'returns.attachments', 'followUps.user', 'followUps.attachments', 'followUps.document');

        return view('ntr.mdas.show', ['mda' => $mda, 'outstanding' => $mda->outstandingPeriods(), 'officer' => NtrAccess::isOfficer($request->user()),
            'kinds' => FollowUpKind::options(), 'months' => $this->months(), 'user' => $request->user()]);
    }

    public function edit(Request $request, NtrMda $mda): View
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);

        return view('ntr.mdas.form', ['mda' => $mda, 'kinds' => MdaKind::options(), 'officers' => NtrAccess::officers()]);
    }

    public function update(Request $request, NtrMda $mda): RedirectResponse
    {
        abort_unless(NtrAccess::isOfficer($request->user()), 403);
        $this->service->saveMda($mda, $this->validated($request, $mda), $request->user());

        return redirect()->route('ntr.mdas.show', $mda)->with('status', 'Saved.');
    }

    private function validated(Request $request, ?NtrMda $mda): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200', Rule::unique('ntr_mdas', 'name')->ignore($mda?->id)],
            'abbreviation' => ['nullable', 'string', 'max:20'], 'kind' => ['required', Rule::enum(MdaKind::class)],
            'parent' => ['nullable', 'string', 'max:200'], 'revenue_items' => ['nullable', 'string', 'max:5000'],
            'address' => ['nullable', 'string', 'max:300'], 'contact_name' => ['nullable', 'string', 'max:150'], 'contact_title' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:150'],
            'frequency' => ['required', 'in:monthly,quarterly'], 'returns_from' => ['required', 'date_format:Y-m'],
            'desk_officer_id' => ['nullable', 'integer', Rule::in(NtrAccess::officers()->pluck('id')->all())],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['desk_officer_id.in' => 'Choose an officer of Non-Tax Revenue.']);
        $data['returns_from'] = CarbonImmutable::createFromFormat('!Y-m', $data['returns_from'])->toDateString();
        $data['is_active'] = $mda ? $request->boolean('is_active') : true; // a new MDA collects; it is stopped on its edit page

        return $data;
    }

    /** @return array<int, string> */
    private function months(): array
    {
        return collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => CarbonImmutable::create(2000, $m, 1)->format('F')])->all();
    }
}
