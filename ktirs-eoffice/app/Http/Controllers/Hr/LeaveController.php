<?php

namespace App\Http\Controllers\Hr;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\StaffRecord;
use App\Services\DocumentSigner;
use App\Services\DocumentWorkflow;
use App\Services\Files\FileService;
use App\Services\Hr\LeaveService;
use App\Support\CsvReader;
use App\Support\Roles;
use App\Support\SigningGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The leave register, the leave calendar, and HR's grant of a leave application. */
class LeaveController extends Controller
{
    public function __construct(private LeaveService $leave) {}

    public function index(Request $request): View|StreamedResponse
    {
        $this->authorize('viewAny', StaffRecord::class);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'type' => ['nullable', 'integer'],
            'directorate' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:granted,cancelled,current,upcoming'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $year = (int) ($filters['year'] ?? now()->year);

        $visible = StaffRecord::query()->visibleTo($request->user())->select('id');
        $query = LeaveRecord::query()->whereIn('staff_record_id', $visible)->where('year', $year)
            ->with('staff.directorate', 'type', 'document', 'relief', 'granter')
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('leave_type_id', $t))
            ->when($filters['directorate'] ?? null, fn ($q, $d) => $q->whereHas('staff', fn ($s) => $s->where('directorate_id', $d)))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->whereHas('staff', fn ($s) => $s->search($t)))
            ->when(($filters['status'] ?? null) === 'current', fn ($q) => $q->onDate(today()))
            ->when(($filters['status'] ?? null) === 'upcoming', fn ($q) => $q->granted()->whereDate('start_date', '>', today()))
            ->when(in_array($filters['status'] ?? null, ['granted', 'cancelled'], true), fn ($q) => $q->where('status', $filters['status']))
            ->orderByDesc('start_date');

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($query) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['File number', 'Name', 'Directorate', 'Leave', 'From', 'To', 'Resume', 'Days', 'Status', 'Application', 'Relief officer', 'Granted by']);
                $query->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, array_map([CsvReader::class, 'safe'], [
                            $r->staff?->file_number, $r->staff?->formalName(), $r->staff?->directorate?->abbreviation, $r->type->name,
                            $r->start_date->toDateString(), $r->end_date->toDateString(), $r->resumption_date->toDateString(), $r->days,
                            ucfirst($r->status), $r->document?->reference, $r->relief?->name, $r->granter?->name,
                        ]));
                    }
                });
                fclose($out);
            }, "leave-register-{$year}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('hr.leave.index', [
            'records' => $query->paginate(30)->withQueryString(),
            'filters' => $filters,
            'year' => $year,
            'types' => LeaveType::orderBy('sort')->get(),
            'directorates' => Directorate::ordered()->get(),
            'onLeaveToday' => LeaveRecord::onDate(today())->whereIn('staff_record_id', $visible)->count(),
        ]);
    }

    /** Month grid: who is away on which day. */
    public function calendar(Request $request): View
    {
        $this->authorize('viewAny', StaffRecord::class);
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'directorate' => ['nullable', 'integer']]);
        $month = isset($data['month']) ? Carbon::createFromFormat('!Y-m', $data['month']) : today()->startOfMonth();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $records = LeaveRecord::granted()
            ->whereIn('staff_record_id', StaffRecord::query()->visibleTo($request->user())
                ->when($data['directorate'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))->select('id'))
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
            ->with('staff.directorate', 'type')->orderBy('start_date')->get()
            ->groupBy('staff_record_id');

        return view('hr.leave.calendar', [
            'month' => $month,
            'days' => collect(range(1, $month->daysInMonth))->map(fn ($d) => $start->copy()->day($d)),
            'rows' => $records,
            'directorates' => Directorate::ordered()->get(),
            'filters' => $data,
        ]);
    }

    /** HR records leave directly (e.g. for staff without a login, or approved on paper). */
    public function store(Request $request, StaffRecord $staff): RedirectResponse
    {
        $this->authorize('update', $staff);
        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'relief_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['leave_type_id' => 'type of leave', 'start_date' => 'first day', 'end_date' => 'last day']);

        $type = LeaveType::findOrFail($data['leave_type_id']);
        $start = Carbon::parse($data['start_date']);
        $end = Carbon::parse($data['end_date']);
        if ($errors = $this->leave->check($staff, $type, $start, $end)) {
            throw ValidationException::withMessages($errors);
        }
        $record = $this->leave->record($staff, $type, $start, $end, $request->user(), $data);

        return redirect()->to(route('hr.staff.show', $staff).'#leave')
            ->with('status', "{$type->name} recorded: {$record->days} day(s), resuming ".$record->resumption_date->format('D j M Y').'.');
    }

    public function cancel(Request $request, LeaveRecord $leave): RedirectResponse
    {
        $this->authorize('update', $leave->staff);
        abort_unless($leave->status === 'granted', 422);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->leave->cancel($leave, $request->user(), $data['reason']);

        return back()->with('status', 'Leave cancelled; the days are back in the balance.');
    }

    /**
     * HR grants a leave application they hold: checks the balance, writes the
     * leave register, signs (PIN/password) and files the application.
     */
    public function grant(Request $request, Document $document, DocumentWorkflow $workflow): RedirectResponse
    {
        $user = $request->user();
        abort_unless($document->type === DocumentType::LeaveApplication && $document->isOpen() && $document->current_holder_id === $user->id, 403);
        abort_unless($user->can(Roles::MANAGE_STAFF), 403);

        $staff = $document->creator?->staffRecord;
        if (! $staff) {
            throw ValidationException::withMessages(['grant' => 'The applicant has no HR record linked to their account.']);
        }
        if ($staff->user_id === $user->id) {
            throw ValidationException::withMessages(['grant' => 'You cannot grant your own leave. Forward it to another HR officer.']);
        }
        if (! $this->hasRecommendation($document)) {
            throw ValidationException::withMessages(['grant' => 'This application has not been approved by the applicant\'s Director (or higher). Forward it to them first.']);
        }

        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'minute' => ['nullable', 'string', 'max:2000'],
        ], [], ['leave_type_id' => 'type of leave', 'start_date' => 'first day', 'end_date' => 'last day']);

        $type = LeaveType::findOrFail($data['leave_type_id']);
        $start = Carbon::parse($data['start_date']);
        $end = Carbon::parse($data['end_date']);
        if ($errors = $this->leave->check($staff, $type, $start, $end)) {
            throw ValidationException::withMessages($errors);
        }
        DocumentSigner::assertCanSign($user, 'signing_secret');
        $verifiedBy = SigningGuard::check($user, $request->input('signing_secret'));

        $record = DB::transaction(function () use ($document, $staff, $type, $start, $end, $user, $data, $workflow, $verifiedBy) {
            $record = $this->leave->record($staff, $type, $start, $end, $user, [
                'relief_user_id' => $document->meta['relief_user_id'] ?? null,
            ], $document);
            $minute = trim(($data['minute'] ?? '') ?: "{$type->name} granted: {$record->days} day(s), {$start->format('j M')} to {$end->format('j M Y')}; resume {$record->resumption_date->format('D j M Y')}.");
            $workflow->grantLeave($document, $user, $minute, $verifiedBy);
            app(FileService::class)->fileInPersonalFile($document->fresh(), $user);

            return $record;
        });

        return redirect()->route('documents.show', $document)
            ->with('status', "Leave granted and recorded ({$record->days} day(s)). The signed copy is ready and the applicant has been notified.");
    }

    /** An approval signature by someone other than the applicant (the EC's own leave needs none). */
    public function hasRecommendation(Document $document): bool
    {
        return $document->creator?->isEc()
            || $document->signatures()->where('kind', 'approval')->where('user_id', '!=', $document->created_by)->exists();
    }
}
