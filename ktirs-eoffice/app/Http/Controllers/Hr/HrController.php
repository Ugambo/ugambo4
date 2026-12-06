<?php

namespace App\Http\Controllers\Hr;

use App\Enums\DocumentType;
use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\LeaveRecord;
use App\Models\Posting;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Support\CsvReader;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** HR overview and reports: staff strength, retirements due. */
class HrController extends Controller
{
    public function dashboard(Request $request): View
    {
        $this->authorize('viewAny', StaffRecord::class);
        $user = $request->user();
        $visible = fn () => StaffRecord::query()->visibleTo($user);

        $inService = $visible()->inService();
        $retiring = $this->retirements($visible(), 12);

        return view('hr.dashboard', [
            'tiles' => [
                'in_service' => (clone $inService)->count(),
                'without_account' => (clone $inService)->whereNull('user_id')->count(),
                'on_leave' => LeaveRecord::onDate(today())->whereIn('staff_record_id', $visible()->select('id'))->count(),
                'retiring_12' => $retiring->count(),
                'scheduled_postings' => Posting::where('status', 'scheduled')->whereIn('staff_record_id', $visible()->select('id'))->count(),
                'hr_items' => Document::open()->where('current_holder_id', $user->id)
                    ->whereIn('type', [DocumentType::LeaveApplication->value, DocumentType::HrRequest->value])->count(),
            ],
            'byDirectorate' => $this->strengthRows($visible()->inService())->take(12),
            'retiring' => $retiring->take(8),
            'onLeave' => LeaveRecord::onDate(today())->whereIn('staff_record_id', $visible()->select('id'))
                ->with('staff.directorate', 'type')->orderBy('end_date')->limit(10)->get(),
            'upcomingPostings' => Posting::where('status', 'scheduled')->whereIn('staff_record_id', $visible()->select('id'))
                ->with('staff', 'toDirectorate', 'toDepartment')->orderBy('effective_date')->limit(8)->get(),
            'hrInbox' => Document::open()->where('current_holder_id', $user->id)
                ->whereIn('type', [DocumentType::LeaveApplication->value, DocumentType::HrRequest->value])
                ->with('creator')->inboxOrder()->limit(8)->get(),
            'canManage' => $user->can('create', StaffRecord::class),
        ]);
    }

    /** Staff strength by directorate, rank, gender and grade band. */
    public function strength(Request $request): View|StreamedResponse
    {
        $this->authorize('viewAny', StaffRecord::class);
        $query = StaffRecord::query()->visibleTo($request->user())->inService();
        $rows = $this->strengthRows($query);

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, array_merge(['Directorate', 'Total', 'Male', 'Female'], array_map(fn ($r) => $r->shortLabel(), Rank::cases()), ['GL 1–6', 'GL 7–12', 'GL 13–17', 'No account']));
                foreach ($rows as $r) {
                    fputcsv($out, array_map([CsvReader::class, 'safe'], array_merge([$r['name'], $r['total'], $r['male'], $r['female']], array_values($r['ranks']), [$r['junior'], $r['middle'], $r['senior'], $r['no_account']])));
                }
                fclose($out);
            }, 'staff-strength-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('hr.reports.strength', ['rows' => $rows, 'ranks' => Rank::cases()]);
    }

    public function retirementsReport(Request $request): View|StreamedResponse
    {
        $this->authorize('viewAny', StaffRecord::class);
        $months = (int) ($request->validate(['months' => ['nullable', 'integer', 'in:3,6,12,24,36']])['months'] ?? 12);
        $rows = $this->retirements(StaffRecord::query()->visibleTo($request->user()), $months);

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['File number', 'Name', 'Directorate', 'Designation', 'Grade', 'Retirement date', 'Basis']);
                foreach ($rows as $r) {
                    fputcsv($out, array_map([CsvReader::class, 'safe'], [$r->file_number, $r->formalName(), $r->directorate?->abbreviation, $r->designation, $r->gradeLabel(), $r->retirementDate()?->toDateString(), $this->basis($r)]));
                }
                fclose($out);
            }, 'retirements-due-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('hr.reports.retirements', ['rows' => $rows, 'months' => $months, 'basis' => fn ($r) => $this->basis($r)]);
    }

    /** In-service staff whose statutory retirement falls within $months (or has passed). */
    public function retirements($query, int $months): Collection
    {
        $limit = today()->addMonths($months);

        return $query->inService()
            ->where(fn ($q) => $q->whereNotNull('date_of_birth')->orWhereNotNull('date_of_first_appointment'))
            ->with('directorate', 'department')->get()
            ->filter(fn (StaffRecord $r) => $r->retirementDate()?->lte($limit))
            ->sortBy(fn (StaffRecord $r) => $r->retirementDate()->timestamp)->values();
    }

    private function basis(StaffRecord $r): string
    {
        $byAge = $r->date_of_birth?->copy()->addYears((int) Setting::get('retirement_age', 60));

        return $byAge && $r->retirementDate()->equalTo($byAge) ? 'Age' : 'Years of service';
    }

    private function strengthRows($query): Collection
    {
        $records = $query->get(['id', 'directorate_id', 'gender', 'rank', 'grade_level', 'user_id']);
        $names = Directorate::ordered()->pluck('name', 'id');

        return $records->groupBy(fn ($r) => $r->directorate_id ?? 0)
            ->map(fn (Collection $group, $id) => [
                'name' => $id ? ($names[$id] ?? 'Unknown') : 'No directorate (Office of the EC etc.)',
                'total' => $group->count(),
                'male' => $group->where('gender', 'male')->count(),
                'female' => $group->where('gender', 'female')->count(),
                'ranks' => collect(Rank::cases())->mapWithKeys(fn (Rank $rank) => [$rank->value => $group->filter(fn ($r) => $r->rank === $rank)->count()])->all(),
                'junior' => $group->filter(fn ($r) => $r->grade_level && $r->grade_level <= 6)->count(),
                'middle' => $group->filter(fn ($r) => $r->grade_level >= 7 && $r->grade_level <= 12)->count(),
                'senior' => $group->filter(fn ($r) => $r->grade_level >= 13)->count(),
                'no_account' => $group->whereNull('user_id')->count(),
            ])
            ->sortByDesc('total')->values();
    }
}
