<?php

namespace App\Http\Controllers\Hr;

use App\Enums\EmploymentType;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\StaffRecord;
use App\Support\CsvReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bulk entry of staff records from a spreadsheet (saved as CSV). Every row is
 * checked first; if any row has an error nothing is imported.
 */
class StaffImportController extends Controller
{
    public const COLUMNS = [
        'file_number', 'title', 'surname', 'first_name', 'other_names', 'gender', 'date_of_birth', 'phone', 'email',
        'rank', 'designation', 'cadre', 'grade_level', 'step', 'employment_type', 'directorate', 'department',
        'date_of_first_appointment', 'date_of_present_appointment', 'state_of_origin', 'lga',
    ];

    private const REQUIRED = ['file_number', 'surname', 'first_name', 'gender', 'rank'];

    private const MAX_ROWS = 2000;

    public function create(): View
    {
        $this->authorize('create', StaffRecord::class);

        return view('hr.import.create', [
            'columns' => self::COLUMNS,
            'required' => self::REQUIRED,
            'ranks' => Rank::cases(),
            'employmentTypes' => EmploymentType::options(),
            'directorates' => Directorate::ordered()->with('departments')->get(),
        ]);
    }

    public function template(): StreamedResponse
    {
        $this->authorize('create', StaffRecord::class);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['KT10234', 'Mal.', 'Ibrahim', 'Musa', 'Danjuma', 'male', '1985-03-14', '08030000000', 'musa.ibrahim@irs.kt.gov.ng',
                'staff', 'Revenue Officer II', 'Revenue', '8', '2', 'permanent', 'FOD', 'Funtua Area Revenue Office', '2012-06-01', '2020-01-01', 'Katsina', 'Funtua']);
            fputcsv($out, ['KT10235', 'Hajiya', 'Sani', 'Amina', '', 'female', '14/07/1979', '', '',
                'director', 'Director', 'Administration', '16', '1', 'permanent', 'AGSD', '', '05/03/2004', '', 'Katsina', 'Daura']);
            fclose($out);
        }, 'ktirs-staff-records-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request): RedirectResponse|View
    {
        $this->authorize('create', StaffRecord::class);
        $request->validate([
            'file' => ['required', 'file', 'max:4096', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
        ]);

        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), self::REQUIRED, self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows) {
            return back()->withErrors(['file' => 'The file has no data rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Import at most '.self::MAX_ROWS.' records per file.']);
        }

        $directorates = Directorate::with('departments')->get();
        $errors = [];
        $prepared = [];
        $seen = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            [$data, $rowErrors] = $this->prepareRow($row, $directorates);
            $key = strtolower($data['file_number'] ?? '');
            if ($key !== '' && isset($seen[$key])) {
                $rowErrors[] = "file number {$data['file_number']} appears twice in the file (line {$seen[$key]})";
            }
            $seen[$key] = $line;
            $rowErrors ? $errors[$line] = $rowErrors : $prepared[] = $data;
        }

        if ($errors) {
            return view('hr.import.errors', ['errors_by_line' => $errors, 'total' => count($rows)]);
        }

        $count = DB::transaction(function () use ($prepared, $request) {
            foreach ($prepared as $data) {
                $record = new StaffRecord(collect($data)->except(['directorate_id', 'department_id'])->all());
                $record->directorate_id = $data['directorate_id'];
                $record->department_id = $data['department_id'];
                $record->date_posted_to_current = $data['date_of_present_appointment'] ?? $data['date_of_first_appointment'] ?? today();
                $record->status = StaffStatus::Active;
                $record->created_by = $request->user()->id;
                $record->updated_by = $request->user()->id;
                $record->save();
            }
            activity('hr')->causedBy($request->user())->event('import')->withProperties(['count' => count($prepared)])->log('Imported staff records from CSV');

            return count($prepared);
        });

        return redirect()->route('hr.staff.index', ['account' => 'no'])
            ->with('status', "{$count} staff record(s) imported. ICT can now create their login accounts (Admin → Staff without accounts).");
    }

    /** @return array{0: array, 1: string[]} */
    private function prepareRow(array $row, $directorates): array
    {
        $errors = [];

        $rank = $this->parseRank($row['rank'] ?? '');
        if (! $rank) {
            $errors[] = 'rank "'.($row['rank'] ?? '').'" is not one of: ec, ed, director, hod, staff';
        }
        $gender = match (strtolower($row['gender'] ?? '')) {
            'm', 'male' => 'male',
            'f', 'female' => 'female',
            default => null,
        };
        if (! $gender) {
            $errors[] = 'gender must be male or female';
        }
        $employment = ($row['employment_type'] ?? '') === '' ? EmploymentType::Permanent : EmploymentType::tryFrom(strtolower($row['employment_type']));
        if (! $employment) {
            $errors[] = 'employment type must be one of: '.implode(', ', array_keys(EmploymentType::options()));
        }

        $directorate = null;
        if (($row['directorate'] ?? '') !== '') {
            $needle = strtolower($row['directorate']);
            $directorate = $directorates->first(fn ($d) => strtolower($d->abbreviation) === $needle || strtolower($d->name) === $needle);
            if (! $directorate) {
                $errors[] = 'department "'.$row['directorate'].'" not found (use its code or full name)';
            }
        }
        $department = null;
        if (($row['department'] ?? '') !== '') {
            if (! $directorate) {
                $errors[] = 'a unit needs a department (directorate column)';
            } else {
                $needle = strtolower($row['department']);
                $department = $directorate->departments->first(fn (Department $d) => strtolower($d->name) === $needle || strtolower((string) $d->abbreviation) === $needle);
                if (! $department) {
                    $errors[] = 'unit "'.$row['department'].'" not found in '.$directorate->abbreviation;
                }
            }
        }

        $dates = [];
        foreach (['date_of_birth', 'date_of_first_appointment', 'date_of_present_appointment'] as $field) {
            $value = $row[$field] ?? '';
            if ($value === '') {
                $dates[$field] = null;

                continue;
            }
            $parsed = $this->parseDate($value);
            if (! $parsed || $parsed->isFuture()) {
                $errors[] = str_replace('_', ' ', $field).' "'.$value.'" is not a valid past date (use YYYY-MM-DD or DD/MM/YYYY)';
            }
            $dates[$field] = $parsed?->toDateString();
        }
        if ($dates['date_of_birth'] && $dates['date_of_first_appointment'] && $dates['date_of_first_appointment'] <= $dates['date_of_birth']) {
            $errors[] = 'first appointment must be after the date of birth';
        }

        $validator = Validator::make($row, [
            'file_number' => ['required', 'max:40', 'regex:/^[A-Za-z0-9\/\-_.]+$/', Rule::unique('staff_records', 'file_number'), Rule::unique('users', 'staff_id')],
            'surname' => ['required', 'max:80'],
            'first_name' => ['required', 'max:80'],
            'other_names' => ['nullable', 'max:80'],
            'title' => ['nullable', 'max:20'],
            'phone' => ['nullable', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'designation' => ['nullable', 'max:150'],
            'cadre' => ['nullable', 'max:80'],
            'grade_level' => ['nullable', 'integer', 'min:1', 'max:17'],
            'step' => ['nullable', 'integer', 'min:1', 'max:15'],
            'state_of_origin' => ['nullable', 'max:50'],
            'lga' => ['nullable', 'max:80'],
        ], ['file_number.unique' => 'file number :input is already on the roll (or used by a login)']);
        foreach ($validator->errors()->all() as $message) {
            $errors[] = lcfirst(rtrim($message, '.'));
        }

        $n = fn ($v) => ($v ?? '') === '' ? null : $v;

        return [[
            'file_number' => $row['file_number'] ?? null,
            'title' => $n($row['title'] ?? null),
            'surname' => $row['surname'] ?? null,
            'first_name' => $row['first_name'] ?? null,
            'other_names' => $n($row['other_names'] ?? null),
            'gender' => $gender,
            'phone' => $n($row['phone'] ?? null),
            'email' => ($e = $n($row['email'] ?? null)) ? strtolower($e) : null,
            'rank' => $rank,
            'designation' => $n($row['designation'] ?? null) ?? $rank?->label(),
            'cadre' => $n($row['cadre'] ?? null),
            'grade_level' => $n($row['grade_level'] ?? null),
            'step' => $n($row['step'] ?? null),
            'employment_type' => $employment,
            'directorate_id' => $directorate?->id,
            'department_id' => $department?->id,
            'state_of_origin' => $n($row['state_of_origin'] ?? null),
            'lga' => $n($row['lga'] ?? null),
        ] + $dates, $errors];
    }

    private function parseDate(string $value): ?Carbon
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (\Throwable) {
                // try the next format
            }
        }

        return null;
    }

    private function parseRank(string $value): ?Rank
    {
        $value = strtolower(trim($value));
        foreach (Rank::cases() as $rank) {
            if (in_array($value, [$rank->value, strtolower($rank->label()), strtolower($rank->shortLabel())], true)) {
                return $rank;
            }
        }

        return null;
    }
}
