<?php

namespace App\Http\Controllers\Hr;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Posting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Hr\Handover;
use App\Services\Hr\PostingService;
use App\Support\CsvReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The postings and redeployments register. */
class PostingController extends Controller
{
    public function __construct(private PostingService $postings) {}

    public function index(Request $request): View|StreamedResponse
    {
        $this->authorize('viewAny', StaffRecord::class);
        $filters = $request->validate([
            'status' => ['nullable', 'in:scheduled,applied,cancelled'],
            'directorate' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $visible = StaffRecord::query()->visibleTo($request->user())->select('id');
        $query = Posting::query()->whereIn('staff_record_id', $visible)
            ->with('staff', 'fromDirectorate', 'fromDepartment', 'toDirectorate', 'toDepartment', 'handoverTo', 'recorder')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['directorate'] ?? null, fn ($q, $d) => $q->where(fn ($w) => $w->where('to_directorate_id', $d)->orWhere('from_directorate_id', $d)))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('effective_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('effective_date', '<=', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->whereHas('staff', fn ($s) => $s->search($t))->orWhere('reference', 'like', "%{$t}%")))
            ->orderByDesc('effective_date')->orderByDesc('id');

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($query) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Effective', 'File number', 'Name', 'From', 'To', 'New designation', 'Head of', 'Reference', 'Status', 'Items handed over', 'Handed over to']);
                $query->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $p) {
                        fputcsv($out, array_map([CsvReader::class, 'safe'], [
                            $p->effective_date->toDateString(), $p->staff?->file_number, $p->staff?->formalName(),
                            Posting::unitLabel($p->fromDirectorate, $p->fromDepartment), Posting::unitLabel($p->toDirectorate, $p->toDepartment),
                            $p->new_designation, $p->head_of, $p->reference, ucfirst($p->status), $p->items_handed_over, $p->handoverTo?->name,
                        ]));
                    }
                });
                fclose($out);
            }, 'postings-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('hr.postings.index', [
            'postings' => $query->paginate(30)->withQueryString(),
            'filters' => $filters,
            'directorates' => Directorate::ordered()->get(),
        ]);
    }

    public function store(Request $request, StaffRecord $staff, Handover $handover): RedirectResponse
    {
        $this->authorize('update', $staff);
        $data = $request->validate([
            'to_directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'to_department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'new_designation' => ['nullable', 'string', 'max:150'],
            'new_rank' => ['nullable', new Enum(Rank::class)],
            'head_of' => ['nullable', 'in:directorate,department'],
            'effective_date' => ['required', 'date', 'after_or_equal:'.today()->subDays(90)->toDateString(), 'before_or_equal:'.today()->addYear()->toDateString()],
            'reference' => ['nullable', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:500'],
            'handover_to_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
        ], [
            'effective_date.after_or_equal' => 'A posting can be back-dated by at most 90 days.',
        ], ['to_directorate_id' => 'new directorate', 'to_department_id' => 'new department', 'handover_to_id' => 'handover officer']);

        if (! empty($data['to_department_id']) && (int) Department::find($data['to_department_id'])->directorate_id !== (int) ($data['to_directorate_id'] ?? 0)) {
            throw ValidationException::withMessages(['to_department_id' => 'The department must belong to the new directorate.']);
        }
        if ((int) ($data['to_directorate_id'] ?? 0) === (int) $staff->directorate_id && (int) ($data['to_department_id'] ?? 0) === (int) $staff->department_id
            && empty($data['new_designation']) && empty($data['new_rank']) && empty($data['head_of'])) {
            throw ValidationException::withMessages(['to_directorate_id' => 'That is the officer\'s current unit. Choose where they are going.']);
        }
        if (($data['head_of'] ?? null) === 'directorate' && empty($data['to_directorate_id'])) {
            throw ValidationException::withMessages(['head_of' => 'Choose the directorate they will head.']);
        }
        if (($data['head_of'] ?? null) === 'department' && empty($data['to_department_id'])) {
            throw ValidationException::withMessages(['head_of' => 'Choose the department they will head.']);
        }
        if (! empty($data['head_of']) && ! $staff->user_id) {
            throw ValidationException::withMessages(['head_of' => 'Headship goes with a login account. Ask ICT to create one first.']);
        }
        $to = ! empty($data['handover_to_id']) ? User::find($data['handover_to_id']) : null;
        if ($staff->user && $to && $to->is($staff->user)) {
            throw ValidationException::withMessages(['handover_to_id' => 'Choose someone else to take over the open items.']);
        }
        if ($staff->user && ! $to && $handover->openItems($staff->user) > 0) {
            throw ValidationException::withMessages(['handover_to_id' => $staff->user->name.' holds '.$handover->openItems($staff->user).' open item(s). Choose who takes them over.']);
        }

        $posting = $this->postings->schedule($staff, $data, $request->user());

        $message = $posting->status === 'applied'
            ? 'Posting took effect.'.($posting->items_handed_over ? " {$posting->items_handed_over} open item(s) handed over to {$posting->handoverTo->name}." : '')
            : 'Posting recorded. It takes effect on '.$posting->effective_date->format('j M Y').'.';

        return redirect()->to(route('hr.staff.show', $staff).'#history')->with('status', $message);
    }

    public function apply(Request $request, Posting $posting): RedirectResponse
    {
        $this->authorize('update', $posting->staff);
        abort_unless($posting->status === 'scheduled', 422);
        $this->postings->apply($posting, $request->user());

        return back()->with('status', 'Posting applied now.');
    }

    public function cancel(Request $request, Posting $posting): RedirectResponse
    {
        $this->authorize('update', $posting->staff);
        $this->postings->cancel($posting, $request->user());

        return back()->with('status', 'Posting cancelled.');
    }
}
