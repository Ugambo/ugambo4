<?php

namespace App\Http\Controllers\Hr;

use App\Enums\IdCardReason;
use App\Enums\IdCardStatus;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\IdCard;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Services\Hr\IdCardDesign;
use App\Services\Hr\IdCardPdf;
use App\Services\Hr\IdCardService;
use App\Support\IdCardAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Staff ID cards: the officer's own card and requests; HR's register, printing and hand-over. */
class IdCardController extends Controller
{
    public function __construct(private IdCardService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $manager = IdCardAccess::isManager($user);
        $register = IdCardAccess::seesRegister($user);
        $staff = $user->staffRecord;
        $notice = (int) Setting::get('id_card_notice_days', 30);

        $list = null;
        $counts = collect();
        if ($register) {
            $view = (string) $request->query('view', $manager ? 'to_do' : 'all');
            $counts = IdCard::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $list = IdCard::with('staff.directorate')
                ->when($view === 'to_do', fn ($q) => $q->whereIn('status', [IdCardStatus::Requested->value, IdCardStatus::Approved->value, IdCardStatus::Printed->value]))
                ->when($view === 'expiring', fn ($q) => $q->where('status', IdCardStatus::Issued->value)->whereDate('expires_on', '<=', today()->addDays($notice)))
                ->when($view === 'leavers', fn ($q) => $q->where('status', IdCardStatus::Issued->value)->whereHas('staff', fn ($s) => $s->withTrashed()->whereNotIn('status', [StaffStatus::Active->value, StaffStatus::Suspended->value])))
                ->when(in_array($view, array_column(IdCardStatus::cases(), 'value'), true), fn ($q) => $q->where('status', $view))
                ->when($request->query('directorate'), fn ($q, $d) => $q->whereHas('staff', fn ($s) => $s->where('directorate_id', $d)))
                ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhereHas('staff', fn ($s) => $s->search($t))))
                ->orderByRaw("case status when 'requested' then 0 when 'approved' then 1 when 'printed' then 2 else 3 end")->latest('id')
                ->paginate(50)->withQueryString();
        }

        return view('hr.id-cards.index', [
            'manager' => $manager, 'register' => $register, 'list' => $list, 'counts' => $counts, 'view' => $request->query('view', $manager ? 'to_do' : 'all'),
            'staff' => $staff, 'mine' => $staff ? IdCard::where('staff_record_id', $staff->id)->latest('id')->get() : collect(),
            'reasons' => IdCardReason::options(), 'directorates' => Directorate::orderBy('name')->get(['id', 'name']),
            'expiring' => $register ? IdCard::where('status', IdCardStatus::Issued->value)->whereDate('expires_on', '<=', today()->addDays($notice))->count() : 0,
            'leavers' => $register ? IdCard::where('status', IdCardStatus::Issued->value)->whereHas('staff', fn ($s) => $s->withTrashed()->whereNotIn('status', [StaffStatus::Active->value, StaffStatus::Suspended->value]))->count() : 0,
            'withoutCard' => $manager ? StaffRecord::where('status', StaffStatus::Active->value)->whereDoesntHave('idCards', fn ($q) => $q->whereIn('status', [IdCardStatus::Requested->value, IdCardStatus::Approved->value, IdCardStatus::Printed->value, IdCardStatus::Issued->value]))->count() : 0,
            'staffOptions' => $manager ? StaffRecord::where('status', StaffStatus::Active->value)->rollOrder()->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->displayName(), 'detail' => trim($s->file_number.' · '.$s->designation, ' ·')])->values()->all() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'staff_record_id' => ['nullable', 'integer', 'exists:staff_records,id'], 'reason' => ['nullable', Rule::enum(IdCardReason::class)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $staff = ! empty($data['staff_record_id']) && IdCardAccess::isManager($user) ? StaffRecord::findOrFail($data['staff_record_id']) : $user->staffRecord;
        abort_unless($staff, 403, 'You have no HR record. Ask HR.');
        $card = $this->service->request($staff, isset($data['reason']) ? IdCardReason::from($data['reason']) : null, $data['note'] ?? null, $user);

        return redirect()->route('hr.id-cards.show', $card)->with('status', $card->status === IdCardStatus::Approved ? 'Approved as '.$card->number.'; ready to print.' : 'Sent to HR.');
    }

    public function approveAll(Request $request): RedirectResponse
    {
        $n = $this->service->approveForAll($request->user());

        return redirect()->route('hr.id-cards.index', ['view' => 'approved'])->with('status', $n ? $n.' cards approved for printing.' : 'Every officer in service already has a valid card or one on its way.');
    }

    /** Prints the cards chosen (approved, or printed and not yet handed over) and marks them printed. */
    public function print(Request $request, IdCardPdf $pdf): Response
    {
        $data = $request->validate(['cards' => ['required', 'array', 'min:1', 'max:200'], 'cards.*' => ['integer']], ['cards.required' => 'Tick the cards to print.']);
        $cards = IdCard::with('staff.directorate', 'staff.department')->whereIn('id', $data['cards'])->orderBy('id')->get();
        $this->service->markPrinted($cards, $request->user());
        activity('id_cards')->causedBy($request->user())->event('printed')->withProperties(['ip' => $request->ip(), 'cards' => $cards->pluck('number')->all()])->log('Printed '.$cards->count().' ID cards');

        $cards = IdCard::with('staff')->whereIn('id', $cards->modelKeys())->orderBy('id')->get();

        return $pdf->download($cards, $cards->count() === 1 ? str_replace('/', '-', (string) $cards->first()->number).'.pdf' : 'id-cards-'.now()->format('Ymd-His').'.pdf');
    }

    public function show(Request $request, IdCard $card, IdCardDesign $design): View
    {
        $user = $request->user();
        abort_unless(IdCardAccess::canSee($user, $card), 403);
        $card->load('staff.directorate', 'staff.department', 'requester', 'replaces', 'events.user');

        return view('hr.id-cards.show', [
            'card' => $card, 'manager' => IdCardAccess::isManager($user),
            // The card drawn on the page: as printed, or as it will print from the HR record now
            'face' => $design->item($card) + $design->context(),
            'history' => IdCard::where('staff_record_id', $card->staff_record_id)->where('id', '!=', $card->id)->latest('id')->get(),
        ]);
    }

    /** The card as printed, to look at again (no change). */
    public function view(Request $request, IdCard $card, IdCardPdf $pdf): Response
    {
        abort_unless(IdCardAccess::canSee($request->user(), $card) && $card->printed_at, 404);

        return $pdf->download(collect([$card]), str_replace('/', '-', (string) $card->number).'.pdf');
    }

    public function decide(Request $request, IdCard $card): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:approve,decline'], 'note' => ['nullable', 'required_if:action,decline', 'string', 'max:2000']],
            ['note.required_if' => 'Say why it is not approved.']);
        $this->service->decide($card, $data['action'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['action'] === 'approve' ? 'Approved as '.$card->number.'; ready to print.' : 'Not approved; the officer has been told.');
    }

    public function handOver(Request $request, IdCard $card): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->handOver($card, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Handed over. Any older card of the officer is no longer valid.');
    }

    public function end(Request $request, IdCard $card): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:returned,lost,withdrawn'], 'note' => ['required', 'string', 'max:2000']], ['note.required' => 'Add a note.']);
        $this->service->end($card, IdCardStatus::from($data['status']), $data['note'], $request->user());

        return back()->with('status', 'Recorded. The card shows as not valid when checked.');
    }
}
