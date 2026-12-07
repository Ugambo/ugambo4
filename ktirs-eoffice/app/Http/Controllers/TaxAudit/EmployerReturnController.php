<?php

namespace App\Http\Controllers\TaxAudit;

use App\Http\Controllers\Controller;
use App\Models\EmployerReturn;
use App\Models\RevenueCentre;
use App\Services\TaxAudit\TaxAuditLetters;
use App\Support\CsvReader;
use App\Support\TaxAuditAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The employers' annual returns tracker: each employer's return for a year, due by 31 January of the next. */
class EmployerReturnController extends Controller
{
    private const MAX_ROWS = 5000;

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(TaxAuditAccess::seesAll($user), 403);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'state' => ['nullable', 'in:received,late,outstanding,not_due,pending'],
            'q' => ['nullable', 'string', 'max:100'], 'office' => ['nullable', 'integer'],
        ]);
        $year = (int) ($filters['year'] ?? now()->year - 1);
        $due = EmployerReturn::dueDate($year);
        $base = EmployerReturn::where('year', $year);
        $rows = (clone $base)->with('office')
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('employer_name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%")))
            ->when($filters['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->when(($filters['state'] ?? null) === 'received', fn ($q) => $q->whereNotNull('received_on')->whereDate('received_on', '<=', $due->toDateString()))
            ->when(($filters['state'] ?? null) === 'late', fn ($q) => $q->whereNotNull('received_on')->whereDate('received_on', '>', $due->toDateString()))
            ->when(in_array($filters['state'] ?? null, ['outstanding', 'not_due', 'pending'], true), fn ($q) => $q->whereNull('received_on'))
            ->orderByRaw('received_on is not null')->orderBy('employer_name')->paginate(50)->withQueryString();
        $total = (clone $base)->count();
        $received = (clone $base)->whereNotNull('received_on')->count();

        return view('tax-audit.employers.index', [
            'rows' => $rows, 'year' => $year, 'due' => $due, 'filters' => $filters,
            'summary' => ['total' => $total, 'received' => $received, 'late' => (clone $base)->whereDate('received_on', '>', $due->toDateString())->count(), 'pending' => $total - $received,
                'paye' => (float) (clone $base)->sum('paye_deducted')],
            'offices' => RevenueCentre::ordered()->get(['id', 'name']), 'canEdit' => TaxAuditAccess::isAuditor($user),
            'previousCount' => EmployerReturn::where('year', $year - 1)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'employer_name' => ['required', 'string', 'max:200', Rule::unique('employer_returns')->where('year', $request->integer('year'))],
            'tin' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:255'], 'revenue_centre_id' => ['nullable', 'integer', 'exists:revenue_centres,id'],
        ], ['employer_name.unique' => 'This employer is already on the list for that year.']);
        EmployerReturn::create($data + ['recorded_by' => $request->user()->id]);

        return back()->with('status', 'Employer added.');
    }

    /** Records the return received (or corrects it). */
    public function update(Request $request, EmployerReturn $employerReturn): RedirectResponse
    {
        $this->authorizeEdit($request);
        $data = $request->validate([
            'received_on' => ['nullable', 'date', 'before_or_equal:today'], 'staff_count' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'total_emoluments' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'], 'paye_deducted' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);
        $employerReturn->fill($data + ['recorded_by' => $request->user()->id])->save();
        activity('tax_audit')->causedBy($request->user())->performedOn($employerReturn)->event('employer_return')
            ->withProperties(['employer' => $employerReturn->employer_name, 'year' => $employerReturn->year, 'received_on' => $data['received_on'] ?? null])
            ->log(($data['received_on'] ?? null) ? 'Recorded the '.$employerReturn->year.' annual return of '.$employerReturn->employer_name : 'Updated the '.$employerReturn->year.' annual return of '.$employerReturn->employer_name);

        return back()->with('status', $employerReturn->employer_name.': saved.');
    }

    /** Prints reminder letters to the employers chosen (or every outstanding one) and records that they were reminded. */
    public function remind(Request $request, TaxAuditLetters $letters): Response|RedirectResponse
    {
        $this->authorizeEdit($request);
        $data = $request->validate(['year' => ['required', 'integer'], 'ids' => ['nullable', 'array', 'max:500'], 'ids.*' => ['integer']]);
        $returns = EmployerReturn::where('year', $data['year'])->whereNull('received_on')
            ->when($data['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))->orderBy('employer_name')->limit(500)->get();
        if ($returns->isEmpty()) {
            return back()->withErrors(['ids' => 'No outstanding employer was chosen.']);
        }
        if (now()->lte(EmployerReturn::dueDate((int) $data['year']))) {
            return back()->withErrors(['ids' => 'The '.$data['year'].' returns are not due until 31 January '.($data['year'] + 1).'.']);
        }
        EmployerReturn::whereIn('id', $returns->pluck('id'))->update(['reminded_on' => today(), 'reminders' => DB::raw('reminders + 1')]);
        activity('tax_audit')->causedBy($request->user())->event('employer_reminders')
            ->withProperties(['year' => $data['year'], 'count' => $returns->count()])->log('Printed '.$returns->count().' reminder(s) to employers for '.$data['year']);

        return $letters->employerReminders($returns, (int) $data['year']);
    }

    /** Starts a year's list from the employers on last year's. */
    public function copy(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);
        $year = (int) $request->validate(['year' => ['required', 'integer', 'min:2001', 'max:2100']])['year'];
        $have = EmployerReturn::where('year', $year)->pluck('employer_name')->map(fn ($n) => mb_strtolower($n))->flip();
        $added = 0;
        EmployerReturn::where('year', $year - 1)->orderBy('id')->get()->each(function (EmployerReturn $r) use ($year, $have, $request, &$added) {
            if (! isset($have[mb_strtolower($r->employer_name)])) {
                EmployerReturn::create(['year' => $year, 'employer_name' => $r->employer_name, 'tin' => $r->tin, 'address' => $r->address, 'revenue_centre_id' => $r->revenue_centre_id, 'recorded_by' => $request->user()->id]);
                $added++;
            }
        });

        return back()->with('status', $added.' employer(s) copied from '.($year - 1).'.');
    }

    public function importForm(Request $request): View
    {
        $this->authorizeEdit($request);

        return view('tax-audit.employers.import', ['year' => (int) $request->integer('year', now()->year - 1), 'offices' => RevenueCentre::ordered()->get(['code', 'name'])]);
    }

    public function template(Request $request): StreamedResponse
    {
        $this->authorizeEdit($request);
        $year = (int) $request->integer('year', now()->year - 1);

        return response()->streamDownload(function () use ($year) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['employer_name', 'tin', 'address', 'office_code', 'received_on', 'staff_count', 'total_emoluments', 'paye_deducted']);
            foreach (EmployerReturn::where('year', $year)->with('office')->orderBy('employer_name')->get() as $r) {
                fputcsv($out, [CsvReader::safe($r->employer_name), $r->tin, CsvReader::safe((string) $r->address), $r->office?->code, $r->received_on?->toDateString(), $r->staff_count, $r->total_emoluments, $r->paye_deducted]);
            }
            fclose($out);
        }, 'employer-returns-'.$year.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request): RedirectResponse|View
    {
        $this->authorizeEdit($request);
        $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100'], 'file' => ['required', 'file', 'max:4096', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);
        $year = (int) $request->input('year');
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['employer_name'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows || count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => $rows ? 'Import at most '.self::MAX_ROWS.' rows per file.' : 'The file has no data rows.']);
        }
        $offices = RevenueCentre::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $errors = [];
        $prepared = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $problems = [];
            $name = trim($row['employer_name'] ?? '');
            $office = strtoupper(trim($row['office_code'] ?? ''));
            $received = trim($row['received_on'] ?? '');
            $receivedOn = null;
            if ($name === '' || mb_strlen($name) > 200) {
                $problems[] = 'employer_name is required (at most 200 characters)';
            } elseif (isset($seen[mb_strtolower($name)])) {
                $problems[] = 'the employer is listed twice (also on line '.$seen[mb_strtolower($name)].')';
            }
            if ($office !== '' && ! isset($offices[$office])) {
                $problems[] = 'office_code "'.$office.'" is not a revenue office';
            }
            if ($received !== '') {
                $receivedOn = self::parseDate($received);
                if (! $receivedOn) {
                    $problems[] = 'received_on must be a date (YYYY-MM-DD or DD/MM/YYYY)';
                } elseif ($receivedOn->isFuture()) {
                    $problems[] = 'received_on is in the future';
                }
            }
            $nums = [];
            foreach (['staff_count', 'total_emoluments', 'paye_deducted'] as $k) {
                $v = str_replace([',', '₦', ' '], '', (string) ($row[$k] ?? ''));
                if ($v !== '' && (! is_numeric($v) || (float) $v < 0)) {
                    $problems[] = $k.' must be a number';
                }
                $nums[$k] = $v === '' ? null : ($k === 'staff_count' ? (int) $v : (float) $v);
            }
            $seen[mb_strtolower($name)] ??= $i + 2;
            $problems ? $errors[$i + 2] = $problems : $prepared[] = ['employer_name' => $name, 'tin' => trim($row['tin'] ?? '') ?: null, 'address' => trim($row['address'] ?? '') ?: null,
                'revenue_centre_id' => $offices[$office] ?? null, 'received_on' => $receivedOn?->toDateString(), ...$nums];
        }
        if ($errors) {
            return view('hr.import.errors', ['errors_by_line' => $errors, 'total' => count($rows), 'back' => route('tax-audit.employers.import', ['year' => $year])]);
        }
        $added = 0;
        DB::transaction(function () use ($prepared, $year, $request, &$added) {
            foreach ($prepared as $p) {
                $existing = EmployerReturn::where('year', $year)->where('employer_name', $p['employer_name'])->first();
                $values = array_filter($p, fn ($v) => $v !== null) + ['recorded_by' => $request->user()->id];
                if ($existing) {
                    $existing->fill($values)->save();
                } else {
                    EmployerReturn::create($values + ['year' => $year]);
                    $added++;
                }
            }
        });
        activity('tax_audit')->causedBy($request->user())->event('import')->withProperties(['year' => $year, 'rows' => count($prepared), 'added' => $added])->log('Imported employers\' annual returns for '.$year);

        return redirect()->route('tax-audit.employers.index', ['year' => $year])->with('status', count($prepared).' row(s) imported, '.$added.' new employer(s).');
    }

    /** A real calendar date written as YYYY-MM-DD or DD/MM/YYYY, else null. */
    private static function parseDate(string $value): ?CarbonImmutable
    {
        if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? CarbonImmutable::create($y, $mo, $d) : null;
    }

    private function authorizeEdit(Request $request): void
    {
        abort_unless(TaxAuditAccess::isAuditor($request->user()), 403);
    }
}
