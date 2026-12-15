<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Models\KeyIssue;
use App\Models\SecurityKey;
use App\Models\User;
use App\Services\Security\SecurityService;
use App\Support\SecurityAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The keys register: which key is where, who signed for it, and when it is due back. */
class KeyController extends Controller
{
    public function __construct(private SecurityService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(SecurityAccess::seesAll($user), 403);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', 'in:all,out,late,lost,retired']]);
        $show = $filters['show'] ?? 'all';
        $keys = SecurityKey::query()->with('currentIssue.holder', 'currentIssue.issuer')
            ->when($show !== 'retired', fn ($q) => $q->where('is_active', true), fn ($q) => $q->where('is_active', false))
            ->when($show === 'out', fn ($q) => $q->whereHas('issues', fn ($i) => $i->out()))
            ->when($show === 'late', fn ($q) => $q->whereHas('issues', fn ($i) => $i->out()->where('due_back_at', '<', now())))
            ->when($show === 'lost', fn ($q) => $q->whereNotNull('lost_at'))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('tag', 'like', "%{$t}%")->orWhere('label', 'like', "%{$t}%")->orWhere('location', 'like', "%{$t}%")))
            ->orderBy('tag')->paginate(50)->withQueryString();
        $edit = $request->integer('edit') ? SecurityKey::find($request->integer('edit')) : null;

        return view('security.keys.index', [
            'keys' => $keys, 'filters' => ['show' => $show] + $filters, 'officer' => SecurityAccess::isOfficer($user), 'manager' => SecurityAccess::isManager($user),
            'edit' => $edit, 'staff' => User::active()->orderBy('name')->get(['id', 'name', 'designation']),
            'due' => SecurityService::defaultDueBack(),
            'recent' => KeyIssue::with('key', 'holder', 'issuer', 'receiver')->latest('issued_at')->limit(15)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(SecurityAccess::isManager($request->user()), 403);
        $key = $this->service->saveKey(null, $this->validated($request, null));

        return redirect()->route('security.keys.index')->with('status', 'Key '.$key->tag.' added to the register.');
    }

    public function update(Request $request, SecurityKey $key): RedirectResponse
    {
        abort_unless(SecurityAccess::isManager($request->user()), 403);
        $this->service->saveKey($key, $this->validated($request, $key));
        if ($request->boolean('found') && $key->lost_at) {
            $this->service->keyFound($key);
        }

        return redirect()->route('security.keys.index')->with('status', 'Saved.');
    }

    public function issue(Request $request, SecurityKey $key): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['issued_to' => ['required', 'integer', 'exists:users,id'], 'due_back_at' => ['nullable', 'date', 'after:now'], 'note' => ['nullable', 'string', 'max:200']]);
        $holder = User::findOrFail($data['issued_to']);
        $this->service->issueKey($key, $holder, isset($data['due_back_at']) ? Carbon::parse($data['due_back_at']) : null, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Key '.$key->tag.' signed out to '.$holder->name.'.');
    }

    public function returned(Request $request, KeyIssue $issue): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $this->service->returnKey($issue, $request->user());

        return back()->with('status', 'Key '.$issue->key->tag.' returned.');
    }

    public function lost(Request $request, KeyIssue $issue): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:200']]);
        $this->service->keyLost($issue, $data['note'], $request->user());

        return back()->with('status', 'Key '.$issue->key->tag.' recorded as lost.');
    }

    private function validated(Request $request, ?SecurityKey $key): array
    {
        $data = $request->validate([
            'tag' => ['required', 'string', 'max:30', Rule::unique('security_keys', 'tag')->ignore($key?->id)], 'label' => ['required', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:200'], 'copies' => ['required', 'integer', 'between:1,50'], 'spare_held_by' => ['nullable', 'string', 'max:150'],
            'is_active' => ['boolean'], 'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $data['tag'] = strtoupper(trim($data['tag']));
        $data['is_active'] = $key ? $request->boolean('is_active') : true;

        return $data;
    }
}
