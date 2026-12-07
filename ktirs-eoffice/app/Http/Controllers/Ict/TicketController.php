<?php

namespace App\Http\Controllers\Ict;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\IctAsset;
use App\Models\IctTicket;
use App\Models\User;
use App\Services\Ict\TicketService;
use App\Support\IctAccess;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The ICT help desk: anyone's requests, and the ICT team's queue. */
class TicketController extends Controller
{
    public function __construct(private TicketService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $officer = IctAccess::isOfficer($user);
        $register = $user->canSeeIctRegister();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', Rule::enum(TicketCategory::class)], 'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'status' => ['nullable', 'string', 'in:open,unassigned,overdue,mine,raised,all,'.implode(',', array_keys(TicketStatus::options()))],
        ]);
        $status = $filters['status'] ?? ($officer ? 'open' : 'raised');
        $tickets = IctAccess::scopeTickets(IctTicket::query(), $user)->with('requester', 'technician', 'department', 'directorate')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'unassigned', fn ($q) => $q->open()->whereNull('assigned_to'))
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'mine', fn ($q) => $q->open()->where('assigned_to', $user->id))
            ->when($status === 'raised', fn ($q) => $q->where('requester_id', $user->id))
            ->when(! in_array($status, ['open', 'unassigned', 'overdue', 'mine', 'raised', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['priority'] ?? null, fn ($q, $p) => $q->where('priority', $p))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")
                ->orWhereHas('requester', fn ($r) => $r->where('name', 'like', "%{$t}%")->orWhere('staff_id', 'like', "%{$t}%"))))
            ->orderByRaw('case when status in (?, ?, ?) then 0 else 1 end', array_map(fn ($s) => $s->value, TicketStatus::open()))
            ->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderBy('due_on')->latest('id')->paginate(25)->withQueryString();

        return view('ict.tickets.index', [
            'tickets' => $tickets, 'filters' => ['status' => $status] + $filters, 'statuses' => TicketStatus::options(), 'categories' => TicketCategory::options(),
            'priorities' => collect(TicketPriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->short()])->all(), 'officer' => $officer, 'register' => $register,
            'toConfirm' => IctTicket::where('requester_id', $user->id)->where('status', TicketStatus::Resolved->value)->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $officer = IctAccess::isOfficer($user);

        return view('ict.tickets.create', [
            'officer' => $officer, 'categories' => TicketCategory::options(), 'priorities' => TicketPriority::options(),
            'myAssets' => IctAsset::active()->where(fn ($q) => $q->where('assigned_to', $user->id)
                ->orWhere(fn ($w) => $w->whereNull('assigned_to')->whereNotNull('directorate_id')->where('directorate_id', $user->directorate_id)))
                ->orderBy('tag')->get(['id', 'tag', 'make', 'model', 'assigned_to']),
            'people' => $officer ? User::active()->orderBy('name')->get(['id', 'name', 'staff_id']) : collect(),
            'assets' => $officer ? IctAsset::active()->with('holder:id,name')->orderBy('tag')->get(['id', 'tag', 'make', 'model', 'assigned_to']) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'requester_id' => ['nullable', 'integer', 'exists:users,id'], 'category' => ['required', Rule::enum(TicketCategory::class)],
            'priority' => ['required', Rule::enum(TicketPriority::class)], 'subject' => ['required', 'string', 'max:255'], 'details' => ['required', 'string', 'max:5000'],
            'ict_asset_id' => ['nullable', 'integer', 'exists:ict_assets,id'], 'take' => ['nullable', 'boolean'],
        ]);
        $ticket = $this->service->raise($data, $request->user());

        return redirect()->route('ict.tickets.show', $ticket)->with('status', 'Request '.$ticket->number.' sent to the ICT help desk.');
    }

    public function show(Request $request, IctTicket $ticket): View
    {
        $user = $request->user();
        abort_unless(IctAccess::canSeeTicket($user, $ticket), 403);
        $officer = IctAccess::isOfficer($user);
        $ticket->load('requester', 'technician', 'resolver', 'creator', 'asset', 'department', 'directorate', 'comments.user');

        return view('ict.tickets.show', [
            'ticket' => $ticket, 'officer' => $officer, 'manager' => IctAccess::isManager($user), 'isRequester' => $ticket->requester_id === $user->id,
            'canConfirm' => $ticket->requester_id === $user->id && $ticket->status === TicketStatus::Resolved,
            'comments' => $officer || $user->can(Roles::VIEW_ICT) ? $ticket->comments : $ticket->comments->reject(fn ($c) => $c->internal)->values(),
            'team' => IctAccess::team(), 'priorities' => TicketPriority::options(),
            'others' => $ticket->ict_asset_id && $officer ? IctTicket::where('ict_asset_id', $ticket->ict_asset_id)->whereKeyNot($ticket->id)->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    public function assign(Request $request, IctTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['required', 'integer', 'exists:users,id'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->assign($ticket, User::findOrFail($data['assigned_to']), $data['note'] ?? null, $request->user());

        return back()->with('status', (int) $data['assigned_to'] === $request->user()->id ? 'The request is with you.' : 'Request assigned.');
    }

    public function comment(Request $request, IctTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'internal' => ['nullable', 'boolean'], 'hold' => ['nullable', 'boolean']]);
        if (! empty($data['hold'])) {
            $this->service->hold($ticket, $data['body'], $request->user());
        } else {
            $this->service->addComment($ticket, $data['body'], ! empty($data['internal']), $request->user());
        }

        return back()->with('status', 'Recorded.');
    }

    public function priority(Request $request, IctTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['priority' => ['required', Rule::enum(TicketPriority::class)], 'reason' => ['required', 'string', 'max:1000']]);
        $this->service->reprioritise($ticket, TicketPriority::from($data['priority']), $data['reason'], $request->user());

        return back()->with('status', 'Priority changed.');
    }

    public function resolve(Request $request, IctTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:5000']]);
        $this->service->resolve($ticket, $data['resolution'], $request->user());

        return back()->with('status', 'Request resolved. The person who asked has been told to confirm.');
    }

    public function close(Request $request, IctTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['rating' => ['nullable', 'integer', 'between:1,5'], 'feedback' => ['nullable', 'string', 'max:2000']]);
        $this->service->close($ticket, isset($data['rating']) ? (int) $data['rating'] : null, $data['feedback'] ?? null, $request->user());

        return back()->with('status', 'Thank you. The request is closed.');
    }

    public function reopen(Request $request, IctTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->service->reopen($ticket, $data['reason'], $request->user());

        return back()->with('status', 'Request reopened.');
    }
}
