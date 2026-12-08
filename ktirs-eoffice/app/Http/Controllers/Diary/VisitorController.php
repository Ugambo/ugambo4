<?php

namespace App\Http\Controllers\Diary;

use App\Http\Controllers\Controller;
use App\Models\DiaryEntry;
use App\Models\Visitor;
use App\Services\Diary\DiaryService;
use App\Support\DiaryAccess;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The visitors register of an office: sign in, what happened, sign out. */
class VisitorController extends Controller
{
    public function __construct(private DiaryService $diary) {}

    public function index(Request $request): View
    {
        $office = DiaryController::office($request);
        $request->validate(['date' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:100']]);
        $day = Carbon::parse($request->input('date', today()))->startOfDay();
        $q = $request->input('q');
        $visitors = Visitor::where('office_id', $office->id)
            ->when($q, fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('organisation', 'like', "%{$q}%")->orWhere('purpose', 'like', "%{$q}%")),
                fn ($w) => $w->whereBetween('arrived_at', [$day, $day->copy()->endOfDay()]))
            ->with('referredTo', 'entry', 'logger')->orderByRaw("case outcome when 'waiting' then 0 else 1 end")->orderByDesc('arrived_at')->limit(200)->get();
        $manages = DiaryAccess::runsOffice($request->user(), $office->id);

        return view('diary.visitors', [
            'office' => $office, 'offices' => DiaryAccess::viewableOffices($request->user()), 'visitors' => $visitors, 'day' => $day, 'q' => $q,
            'manages' => $manages, 'userOptions' => $manages ? UserOptions::active() : [],
            'expected' => $manages && $day->isToday() ? DiaryEntry::where('office_id', $office->id)->active()->where('kind', 'appointment')->onDay(today())->orderBy('starts_at')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $office = DiaryController::office($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'purpose' => ['required', 'string', 'max:255'],
            'tag_no' => ['nullable', 'string', 'max:20'],
            'diary_entry_id' => ['nullable', 'integer'],
        ], [], ['tag_no' => 'visitor tag', 'diary_entry_id' => 'appointment']);
        $visitor = $this->diary->signIn($office->id, $data, $request->user());

        return back()->with('status', $visitor->name.' is signed in.');
    }

    public function outcome(Request $request, Visitor $visitor): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['seen', 'referred', 'left'])],
            'referred_to' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['referred_to' => 'officer']);
        $this->diary->outcome($visitor, $data['outcome'], $data['referred_to'] ?? null, $data['note'] ?? null, $request->user());

        return back()->with('status', $visitor->name.': '.$visitor->fresh('referredTo')->outcomeLabel().'.');
    }

    public function signOut(Request $request, Visitor $visitor): RedirectResponse
    {
        $this->diary->signOut($visitor, $request->user());

        return back()->with('status', $visitor->name.' is signed out.');
    }
}
