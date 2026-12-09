<?php

namespace App\Http\Controllers\Diary;

use App\Http\Controllers\Controller;
use App\Models\DiaryEntry;
use App\Models\Visitor;
use App\Services\Diary\DiaryService;
use App\Support\DiaryAccess;
use App\Support\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Registry's front desk: visitors for the EC's and EDs' offices, signed in and out at the gate. */
class FrontDeskController extends Controller
{
    public function __construct(private DiaryService $diary) {}

    public function index(Request $request): View
    {
        abort_unless(DiaryAccess::isFrontDesk($request->user()), 403);
        $request->validate(['date' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:100']]);
        $day = Carbon::parse($request->input('date', today()))->startOfDay();
        $q = $request->input('q');
        $offices = DiaryAccess::principals();
        $visitors = Visitor::whereIn('office_id', $offices->pluck('id'))
            ->when($q, fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('organisation', 'like', "%{$q}%")->orWhere('purpose', 'like', "%{$q}%")),
                fn ($w) => $w->whereBetween('arrived_at', [$day, $day->copy()->endOfDay()]))
            ->with('office', 'referredTo', 'logger')->orderByRaw('case when left_at is null then 0 else 1 end')->orderByDesc('arrived_at')->limit(200)->get();

        return view('diary.front-desk', [
            'visitors' => $visitors, 'day' => $day, 'q' => $q,
            'offices' => $offices->mapWithKeys(fn ($p) => [$p->id => Office::label($p).' ('.$p->name.')']),
            'expected' => $day->isToday() ? DiaryEntry::whereIn('office_id', $offices->pluck('id'))->active()->where('kind', 'appointment')
                ->onDay(today())->with('office')->orderBy('starts_at')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(DiaryAccess::isFrontDesk($request->user()), 403);
        $data = $request->validate([
            'office_id' => ['nullable', 'integer'],
            'diary_entry_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:150'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'purpose' => ['required', 'string', 'max:255'],
            'tag_no' => ['nullable', 'string', 'max:20'],
        ], [], ['office_id' => 'office', 'tag_no' => 'visitor tag', 'diary_entry_id' => 'appointment']);
        // An expected appointment names the office by itself
        $officeId = ! empty($data['diary_entry_id']) ? DiaryEntry::whereKey($data['diary_entry_id'])->value('office_id') : null;
        $officeId ??= $data['office_id'] ?? null;
        if (! $officeId || ! DiaryAccess::principals()->contains('id', (int) $officeId)) {
            throw ValidationException::withMessages(['office_id' => 'Choose the office the visitor has come to see.']);
        }
        $visitor = $this->diary->signIn((int) $officeId, $data, $request->user());

        return back()->with('status', $visitor->name.' is signed in. The '.Office::label($visitor->office).' has been told.');
    }
}
