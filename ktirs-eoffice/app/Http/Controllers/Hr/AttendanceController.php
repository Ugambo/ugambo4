<?php

namespace App\Http\Controllers\Hr;

use App\Enums\AttendanceExceptionKind;
use App\Enums\AttendanceResolution;
use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceDay;
use App\Models\AttendanceException;
use App\Models\AttendanceOutsideDuty;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Services\DocumentPdfService;
use App\Services\Hr\AttendanceService;
use App\Support\AttendanceAccess;
use App\Support\CsvReader;
use App\Support\HrAccess;
use App\Support\WorkingDays;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Attendance: my days and clocking, exceptions, official duty outside the office, and the registers. */
class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $staff = $user->staffRecord;
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = isset($data['month']) ? Carbon::createFromFormat('!Y-m', $data['month']) : today()->startOfMonth();

        return view('attendance.index', [
            'staff' => $staff,
            'today' => $staff ? $this->attendance->today($staff) : null,
            'device' => $staff ? $this->attendance->deviceFor($staff) : null,
            'mustClock' => $staff && AttendanceAccess::mustClockIn($staff),
            'workingToday' => WorkingDays::isWorkingDay(today()),
            'hours' => [Setting::get('attendance_work_start', '08:00'), Setting::get('attendance_work_end', '16:00'), (int) Setting::get('attendance_grace_minutes', 15)],
            'month' => $month,
            'days' => $staff ? $staff->attendanceDays()->whereBetween('work_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->orderByDesc('work_date')->get() : collect(),
            'summary' => $staff ? $this->attendance->summary(collect([$staff]), $month, min($month->copy()->endOfMonth(), today()))->first() : null,
            'exceptions' => $staff ? AttendanceException::where('staff_record_id', $staff->id)->where(fn ($q) => $q->unresolved()->orWhere('resolved_at', '>=', now()->subDays(30)))
                ->orderByDesc('work_date')->limit(30)->get() : collect(),
            'duties' => $staff ? AttendanceOutsideDuty::where('staff_record_id', $staff->id)->latest()->limit(10)->get() : collect(),
            'confirmer' => $staff ? AttendanceAccess::confirmerFor($staff) : null,
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $day = $this->attendance->clockIn($request->user(), $request->ip());

        return back()->with('status', 'Clocked in at '.$day->clock_in_at->format('H:i').($day->late_minutes ? ', '.$day->late_minutes.' minutes late.' : '.'));
    }

    public function clockOut(Request $request): RedirectResponse
    {
        $day = $this->attendance->clockOut($request->user(), $request->ip());

        return back()->with('status', 'Clocked out at '.$day->clock_out_at->format('H:i').'. '.$day->workedLabel().' today.');
    }

    public function explain(Request $request, AttendanceException $exception): RedirectResponse
    {
        $data = $request->validate(['explanation' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->attendance->explain($exception, $data['explanation'], $request->user());

        return back()->with('status', 'Your explanation has gone to HR.');
    }

    /** HR's queue of exceptions to decide (internal audit and the EC can read it). */
    public function exceptions(Request $request): View
    {
        $user = $request->user();
        abort_unless(AttendanceAccess::seesAll($user), 403);
        $filters = $request->validate([
            'status' => ['nullable', 'in:open,explained,resolved,all'],
            'kind' => ['nullable', Rule::enum(AttendanceExceptionKind::class)],
            'directorate' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'explained';
        $query = AttendanceException::query()->with('staff.directorate', 'resolver')
            ->when($status === 'resolved', fn ($q) => $q->where('status', 'resolved'), fn ($q) => $q->when($status !== 'all', fn ($s) => $s->where('status', $status)))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['directorate'] ?? null, fn ($q, $d) => $q->whereHas('staff', fn ($s) => $s->where('directorate_id', $d)))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->whereHas('staff', fn ($s) => $s->search($t)))
            ->orderByDesc('work_date')->orderBy('id');

        return view('attendance.exceptions', [
            'exceptions' => $query->paginate(30)->withQueryString(),
            'filters' => $filters + ['status' => $status],
            'counts' => AttendanceException::unresolved()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'manager' => AttendanceAccess::isManager($user),
            'resolutions' => AttendanceResolution::options(),
            'kinds' => AttendanceExceptionKind::options(),
            'directorates' => Directorate::ordered()->get(),
        ]);
    }

    public function resolve(Request $request, AttendanceException $exception): RedirectResponse
    {
        $data = $request->validate([
            'resolution' => ['required', Rule::enum(AttendanceResolution::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $resolution = AttendanceResolution::from($data['resolution']);
        $this->attendance->resolve($exception, $resolution, $data['note'] ?? null, $request->user());

        return back()->with('status', $exception->staff->displayName().': '.mb_strtolower($resolution->label()).'.'
            .($resolution === AttendanceResolution::Query ? ' Issue the query itself from Discipline.' : ''));
    }

    /** Official duty outside the office: waiting for me to confirm, mine, and those of the people under me. */
    public function outside(Request $request): View
    {
        $user = $request->user();
        $pending = AttendanceOutsideDuty::where('status', 'pending')->with('staff.directorate', 'requester', 'confirmer')->orderBy('starts_on')->get()
            ->filter(fn ($d) => AttendanceAccess::canConfirm($user, $d))->values();
        $recent = AttendanceAccess::seesRegister($user)
            ? AttendanceOutsideDuty::whereIn('staff_record_id', AttendanceAccess::scopeStaff(StaffRecord::query(), $user)->select('id'))
                ->whereIn('status', ['confirmed', 'declined'])->with('staff', 'decider')->latest('decided_at')->limit(25)->get()
            : collect();

        return view('attendance.outside', [
            'pending' => $pending,
            'recent' => $recent,
            'mine' => $user->staffRecord ? AttendanceOutsideDuty::where('staff_record_id', $user->staffRecord->id)->with('decider', 'confirmer')->latest()->limit(20)->get() : collect(),
            'people' => $this->recordable($request)->get(),
        ]);
    }

    public function askOutside(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'staff_record_id' => ['nullable', 'integer', 'exists:staff_records,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'place' => ['required', 'string', 'max:150'],
            'reason' => ['required', 'string', 'max:500'],
        ], [], ['starts_on' => 'first day', 'ends_on' => 'last day']);
        $staff = isset($data['staff_record_id']) ? StaffRecord::findOrFail($data['staff_record_id']) : $user->staffRecord;
        abort_unless($staff, 403, 'You have no HR record.');
        $duty = $this->attendance->askOutsideDuty($staff, $data, $user);

        return back()->with('status', $duty->status === 'confirmed' ? 'Official duty recorded and confirmed.' : 'Sent to '.($duty->confirmer?->name ?? 'your head').' to confirm.');
    }

    public function decideOutside(Request $request, AttendanceOutsideDuty $duty): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:confirm,decline'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->attendance->decideOutsideDuty($duty, $data['decision'] === 'confirm', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'confirm' ? 'Confirmed.' : 'Not confirmed; the officer has been told.');
    }

    public function cancelOutside(Request $request, AttendanceOutsideDuty $duty): RedirectResponse
    {
        $this->attendance->cancelOutsideDuty($duty, $request->user());

        return back()->with('status', 'Cancelled.');
    }

    /** The day's register: who came, when, and who is away. */
    public function register(Request $request): View|Response
    {
        $user = $request->user();
        abort_unless(AttendanceAccess::seesRegister($user), 403);
        $filters = $request->validate(['date' => ['nullable', 'date'], 'directorate' => ['nullable', 'integer'], 'status' => ['nullable', 'in:'.implode(',', array_merge(array_keys(AttendanceStatus::options()), ['none']))]]);
        $date = isset($filters['date']) ? Carbon::parse($filters['date'])->startOfDay() : today();
        $staff = $this->registerStaff($request, $filters['directorate'] ?? null)->get();
        $days = AttendanceDay::whereIn('staff_record_id', $staff->modelKeys())->whereDate('work_date', $date->toDateString())->with(['recorder', 'device'])->get()->keyBy('staff_record_id');
        $rows = $staff->map(fn ($s) => ['staff' => $s, 'day' => $days->get($s->id)])
            ->when($filters['status'] ?? null, fn ($c, $st) => $c->filter(fn ($r) => $st === 'none' ? ! $r['day'] : $r['day']?->status?->value === $st))->values();

        if ($request->query('export') === 'csv') {
            return $this->csv('attendance-'.$date->toDateString().'.csv', ['File number', 'Name', 'Department', 'Status', 'In', 'Out', 'Late (min)', 'Worked', 'Remarks'],
                $rows->map(fn ($r) => [$r['staff']->file_number, $r['staff']->formalName(), $r['staff']->directorate?->abbreviation, $r['day']?->status?->label() ?? 'Not recorded',
                    $r['day']?->clock_in_at?->format('H:i'), $r['day']?->clock_out_at?->format('H:i'), $r['day']?->late_minutes ?: '', $r['day']?->workedLabel(), $r['day']?->remarks]));
        }
        $tally = collect(AttendanceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $days->filter(fn ($d) => $d->status === $s)->count()]);

        return view('attendance.register', [
            'date' => $date, 'rows' => $rows, 'filters' => $filters, 'tally' => $tally, 'total' => $staff->count(),
            'notRecorded' => $staff->count() - $days->count(), 'working' => WorkingDays::isWorkingDay($date),
            'directorates' => $this->directorates($request), 'canRecord' => AttendanceAccess::isManager($user) || HrAccess::headsAny($user),
        ]);
    }

    /** A month on one page: a code for each officer and day. */
    public function month(Request $request): View|Response
    {
        $user = $request->user();
        abort_unless(AttendanceAccess::seesRegister($user), 403);
        $filters = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'directorate' => ['nullable', 'integer']]);
        $month = isset($filters['month']) ? Carbon::createFromFormat('!Y-m', $filters['month']) : today()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $staff = $this->registerStaff($request, $filters['directorate'] ?? null)->get();
        $days = collect(range(1, $month->daysInMonth))->map(fn ($d) => $month->copy()->day($d));
        $grid = AttendanceDay::whereIn('staff_record_id', $staff->modelKeys())->whereBetween('work_date', [$month->toDateString(), $end->toDateString()])->get()
            ->groupBy('staff_record_id')->map(fn ($c) => $c->keyBy(fn ($d) => $d->work_date->day));
        $summary = $this->attendance->summary($staff, $month, min($end, today()))->keyBy(fn ($r) => $r['staff']->id);
        $workingDays = $days->mapWithKeys(fn ($d) => [$d->day => WorkingDays::isWorkingDay($d)]);
        $directorate = isset($filters['directorate']) ? Directorate::find($filters['directorate']) : null;

        if ($request->query('export') === 'csv') {
            return $this->csv('attendance-'.$month->format('Y-m').'.csv',
                array_merge(['File number', 'Name', 'Department'], $days->map(fn ($d) => $d->format('j'))->all(), ['Present', 'Late', 'Absent', 'Leave', 'Outside', 'Excused']),
                $staff->map(fn ($s) => array_merge([$s->file_number, $s->formalName(), $s->directorate?->abbreviation],
                    $days->map(fn ($d) => $grid->get($s->id)?->get($d->day)?->status?->code() ?? '')->all(),
                    [$summary[$s->id]['present'], $summary[$s->id]['late'], $summary[$s->id]['absent'], $summary[$s->id]['on_leave'], $summary[$s->id]['outside'], $summary[$s->id]['excused']])));
        }
        $data = compact('month', 'staff', 'days', 'grid', 'summary', 'workingDays', 'filters', 'directorate');
        if ($request->query('export') === 'pdf') {
            activity('attendance')->causedBy($user)->event('printed')->log('Printed the attendance register for '.$month->format('F Y'));

            return Pdf::loadView('pdf.attendance-register', $data + [
                'logo' => app(DocumentPdfService::class)->logoDataUri(), 'printedBy' => $user,
                'hours' => Setting::get('attendance_work_start', '08:00').' – '.Setting::get('attendance_work_end', '16:00'),
            ])->setPaper('a4', 'landscape')->setOption(['isRemoteEnabled' => false])->download('attendance-'.$month->format('Y-m').'.pdf');
        }

        return view('attendance.month', $data + ['directorates' => $this->directorates($request)]);
    }

    /** Sums by officer for any period: punctuality, lateness and absence. */
    public function summary(Request $request): View|Response
    {
        $user = $request->user();
        abort_unless(AttendanceAccess::seesRegister($user), 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'directorate' => ['nullable', 'integer'], 'sort' => ['nullable', 'in:name,late,absent,punctuality']]);
        $from = isset($filters['from']) ? Carbon::parse($filters['from']) : today()->startOfMonth();
        $to = min(isset($filters['to']) ? Carbon::parse($filters['to']) : today(), today());
        if ($from->diffInDays($to) > 366) {
            $from = $to->copy()->subYear();
        }
        $rows = $this->attendance->summary($this->registerStaff($request, $filters['directorate'] ?? null)->get(), $from, $to);
        $rows = (match ($filters['sort'] ?? 'name') {
            'late' => $rows->sortByDesc('late_minutes'),
            'absent' => $rows->sortByDesc('absent'),
            'punctuality' => $rows->sortBy(fn ($r) => $r['punctuality'] ?? 101),
            default => $rows,
        })->values();

        if ($request->query('export') === 'csv') {
            return $this->csv('attendance-summary-'.$from->toDateString().'-'.$to->toDateString().'.csv',
                ['File number', 'Name', 'Department', 'Working days', 'Present', 'Late', 'Absent', 'Excused', 'On leave', 'Outside duty', 'Minutes late', 'Average arrival', 'On time %'],
                $rows->map(fn ($r) => [$r['staff']->file_number, $r['staff']->formalName(), $r['staff']->directorate?->abbreviation, $r['working'], $r['present'], $r['late'],
                    $r['absent'], $r['excused'], $r['on_leave'], $r['outside'], $r['late_minutes'], $r['average_in'], $r['punctuality']]));
        }

        return view('attendance.summary', ['rows' => $rows, 'from' => $from, 'to' => $to, 'filters' => $filters, 'directorates' => $this->directorates($request),
            'totals' => ['absent' => $rows->sum('absent'), 'late' => $rows->sum('late'), 'present' => $rows->sum('present')]]);
    }

    public function createRecord(Request $request): View
    {
        $people = $this->recordable($request)->get();
        abort_if($people->isEmpty(), 403);
        $data = $request->validate(['staff' => ['nullable', 'integer'], 'date' => ['nullable', 'date']]);
        $chosen = isset($data['staff']) ? $people->firstWhere('id', (int) $data['staff']) : null;
        $date = isset($data['date']) ? Carbon::parse($data['date']) : today();

        return view('attendance.record', ['people' => $people, 'chosen' => $chosen, 'date' => $date,
            'existing' => $chosen ? AttendanceDay::where('staff_record_id', $chosen->id)->whereDate('work_date', $date->toDateString())->first() : null]);
    }

    public function storeRecord(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'staff_record_id' => ['required', 'integer', 'exists:staff_records,id'],
            'work_date' => ['required', 'date', 'before_or_equal:today', 'after:'.today()->subDays(90)->toDateString()],
            'clock_in' => ['required', 'date_format:H:i'],
            'clock_out' => ['nullable', 'date_format:H:i'],
            'note' => ['required', 'string', 'max:300'],
        ], ['work_date.after' => 'Days more than 90 days ago cannot be changed.'], ['work_date' => 'day', 'clock_in' => 'time in', 'clock_out' => 'time out', 'note' => 'reason']);
        $staff = StaffRecord::findOrFail($data['staff_record_id']);
        $this->attendance->record($staff, $data['work_date'], $data['clock_in'], $data['clock_out'] ?? null, $data['note'], $request->user());

        return redirect()->route('attendance.register', ['date' => $data['work_date']])->with('status', 'Recorded for '.$staff->displayName().'.');
    }

    /** Officers $request's user may record for: everyone (HR) or the people under them. */
    private function recordable(Request $request): Builder
    {
        $user = $request->user();
        if (! AttendanceAccess::isManager($user) && ! HrAccess::headsAny($user)) {
            return StaffRecord::query()->whereRaw('1 = 0');
        }
        $q = StaffRecord::query()->where('status', 'active')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->orderBy('surname')->orderBy('first_name');

        return AttendanceAccess::isManager($user) ? $q : AttendanceAccess::scopeStaff($q, $user)->get()->filter(fn ($s) => AttendanceAccess::canRecordFor($user, $s))
            ->pipe(fn (Collection $c) => StaffRecord::query()->whereKey($c->modelKeys() ?: [0])->orderBy('surname')->orderBy('first_name'));
    }

    private function registerStaff(Request $request, ?int $directorate): Builder
    {
        return AttendanceAccess::scopeStaff(AttendanceAccess::clockingStaff(), $request->user())
            ->when($directorate, fn ($q, $d) => $q->where('directorate_id', $d))
            ->with('directorate')->orderBy('directorate_id')->orderBy('surname')->orderBy('first_name');
    }

    private function directorates(Request $request): Collection
    {
        $user = $request->user();

        return AttendanceAccess::seesAll($user) ? Directorate::ordered()->get() : Directorate::ordered()->whereIn('id', HrAccess::directorateIds($user) ?: [0])->get();
    }

    private function csv(string $name, array $head, Collection $rows): Response
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head);
            foreach ($rows as $row) {
                fputcsv($out, array_map([CsvReader::class, 'safe'], $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
