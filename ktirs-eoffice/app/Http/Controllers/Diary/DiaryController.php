<?php

namespace App\Http\Controllers\Diary;

use App\Http\Controllers\Controller;
use App\Models\AppointmentRequest;
use App\Models\DiaryEntry;
use App\Models\Document;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Diary\DiaryPdf;
use App\Services\Diary\DiaryService;
use App\Support\DiaryAccess;
use App\Support\Office;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The office diary: the week of an office, an engagement and its form, the day's programme (PDF), and
 * "My appointments" for everyone else.
 */
class DiaryController extends Controller
{
    public function __construct(private DiaryService $diary) {}

    /** The office whose diary is open: the one asked for if this person may see it, else their own. */
    public static function office(Request $request): User
    {
        $user = $request->user();
        $asked = $request->integer('office') ?: null;
        if ($asked && DiaryAccess::canView($user, $asked)) {
            return User::findOrFail($asked);
        }
        $own = DiaryAccess::offices($user)[0] ?? null;
        abort_unless($own, 403);

        return User::findOrFail($own);
    }

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! DiaryAccess::runsAny($user)) {
            return redirect()->route('diary.mine');
        }
        $office = self::office($request);
        $request->validate(['week' => ['nullable', 'date']]);
        $monday = Carbon::parse($request->input('week', today()))->startOfWeek(Carbon::MONDAY);
        $end = $monday->copy()->addWeek();
        $rows = DiaryService::agenda($office->id, $monday, $end);

        $days = [];
        for ($d = $monday->copy(); $d->lt($end); $d->addDay()) {
            $next = $d->copy()->addDay();
            $list = $rows->filter(fn ($r) => $r['starts_at']->lt($next) && $r['ends_at']->gt($d))->values();
            if ($list->isNotEmpty() || ! $d->isWeekend()) {
                $days[] = ['date' => $d->copy(), 'rows' => $list];
            }
        }

        return view('diary.index', [
            'office' => $office, 'offices' => DiaryAccess::viewableOffices($user), 'days' => $days, 'monday' => $monday,
            'manages' => DiaryAccess::keepsDiary($user, $office->id),
            'pending' => AppointmentRequest::where('office_id', $office->id)->pending()->count(),
            'waiting' => Visitor::where('office_id', $office->id)->waiting()->whereDate('arrived_at', today())->count(),
        ]);
    }

    /** My appointments: engagements I am invited to, my requests, and the form to ask for one. */
    public function mine(Request $request): View
    {
        $user = $request->user();
        $upcoming = DiaryEntry::active()->where('ends_at', '>=', now()->startOfDay())
            ->where(fn ($q) => $q->whereHas('attendees', fn ($a) => $a->whereKey($user->id)))
            ->with('office')->orderBy('starts_at')->limit(50)->get();
        $requests = AppointmentRequest::where('requested_by', $user->id)->with('office', 'entry')->latest()->limit(30)->get();

        return view('diary.mine', [
            'upcoming' => $upcoming, 'requests' => $requests,
            'principals' => DiaryAccess::principals()->reject(fn ($p) => $p->id === $user->id)->mapWithKeys(fn ($p) => [$p->id => Office::label($p).' ('.$p->name.')']),
            'times' => AppointmentRequest::TIMES,
        ]);
    }

    public function create(Request $request): View
    {
        $office = self::office($request);
        abort_unless(DiaryAccess::keepsDiary($request->user(), $office->id), 403);
        $date = $request->date('date') ?? today();
        $entry = new DiaryEntry(['kind' => 'appointment']);
        // From a letter's page (an invitation, say): its subject, sender and reference
        $doc = $request->filled('reference') ? Document::where('reference', (string) $request->input('reference'))->first() : null;
        if ($doc && $request->user()->can('view', $doc)) {
            $entry->fill(['kind' => 'event', 'title' => Str::limit($doc->subject, 200, ''), 'with_whom' => $doc->external_party]);
            $entry->setRelation('document', $doc);
        }

        return view('diary.form', ['entry' => $entry, 'office' => $office, 'date' => $date, 'userOptions' => UserOptions::active(), 'kinds' => DiaryEntry::KINDS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $office = self::office($request);
        $data = $this->validated($request);
        $entry = $this->diary->schedule($office->id, $data, $request->user());

        return redirect()->route('diary.entries.show', $entry)->with('status', 'In the diary: '.$entry->when().'.');
    }

    public function show(Request $request, DiaryEntry $entry): View
    {
        $user = $request->user();
        abort_unless(DiaryAccess::canSeeEntry($user, $entry), 403);
        $entry->load('attendees', 'office', 'creator', 'document', 'request.requester', 'visitors');
        $manages = DiaryAccess::canManageEntry($user, $entry);
        $office = DiaryAccess::canView($user, $entry->office_id);

        return view('diary.show', [
            'entry' => $entry, 'manages' => $manages, 'officeView' => $office,
            'clashes' => $manages && $entry->isOpen() ? $entry->clashes() : collect(),
            'canOpenDocument' => $entry->document && $user->can('view', $entry->document),
        ]);
    }

    public function edit(Request $request, DiaryEntry $entry): View
    {
        abort_unless(DiaryAccess::canManageEntry($request->user(), $entry) && ! $entry->isCancelled(), 403);
        $entry->load('attendees', 'document');

        return view('diary.form', ['entry' => $entry, 'office' => $entry->office, 'date' => $entry->starts_at, 'userOptions' => UserOptions::active(), 'kinds' => DiaryEntry::KINDS]);
    }

    public function update(Request $request, DiaryEntry $entry): RedirectResponse
    {
        abort_unless(DiaryAccess::canManageEntry($request->user(), $entry), 403);
        $this->diary->update($entry, $this->validated($request), $request->user());

        return redirect()->route('diary.entries.show', $entry)->with('status', 'Saved. Those invited have been told of any change.');
    }

    public function held(Request $request, DiaryEntry $entry): RedirectResponse
    {
        $this->diary->markHeld($entry, $request->user());

        return back()->with('status', 'Marked held.');
    }

    public function cancel(Request $request, DiaryEntry $entry): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->diary->cancel($entry, $data['reason'], $request->user());

        return back()->with('status', 'Cancelled. Those invited have been told.');
    }

    /** The day's programme for the principal, on the letterhead. */
    public function programme(Request $request, DiaryPdf $pdf): Response
    {
        $office = self::office($request);
        $request->validate(['date' => ['nullable', 'date']]);
        $day = Carbon::parse($request->input('date', today()))->startOfDay();
        activity('diary')->causedBy($request->user())->event('printed')->log('Printed the programme of the '.Office::label($office).' for '.$day->format('j M Y'));

        return $pdf->programme($office, $day);
    }

    /** The form's fields, made into what the service takes. */
    public static function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(DiaryEntry::KINDS))],
            'title' => ['required', 'string', 'max:200'],
            'date' => ['required', 'date'],
            'from' => ['required_unless:kind,away', 'nullable', 'date_format:H:i'],
            'to' => ['required_unless:kind,away', 'nullable', 'date_format:H:i'],
            'until' => ['nullable', 'date', 'after_or_equal:date'],
            'location' => ['nullable', 'string', 'max:200'],
            'with_whom' => ['nullable', 'string', 'max:200'],
            'contact' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attendees' => ['nullable', 'array', 'max:40'],
            'attendees.*' => ['integer'],
            'reference' => ['nullable', 'string', 'max:100'],
            'anyway' => ['nullable', 'boolean'],
        ], ['from.required_unless' => 'Give the time it starts.', 'to.required_unless' => 'Give the time it ends.', 'until.after_or_equal' => 'The last day cannot be before the first.'],
            ['with_whom' => 'with whom', 'from' => 'start time', 'to' => 'end time']);

        $date = Carbon::parse($data['date'])->toDateString();
        if ($data['kind'] === 'away') {
            $data['starts_at'] = $date.' 00:00:00';
            $data['ends_at'] = Carbon::parse($data['until'] ?? $date)->addDay()->toDateString().' 00:00:00';
        } else {
            $data['starts_at'] = $date.' '.$data['from'].':00';
            $data['ends_at'] = $date.' '.$data['to'].':00';
        }
        $data['document_id'] = null;
        if ($ref = trim((string) ($data['reference'] ?? ''))) {
            $doc = Document::where('reference', $ref)->first();
            if (! $doc || ! $request->user()->can('view', $doc)) {
                throw ValidationException::withMessages(['reference' => 'No document you can see has that reference.']);
            }
            $data['document_id'] = $doc->id;
        }
        $data['anyway'] = $request->boolean('anyway');

        return $data;
    }
}
