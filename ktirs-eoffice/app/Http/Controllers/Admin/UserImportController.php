<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use App\Support\Password;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bulk import of staff from CSV. All rows are checked first; if any row has
 * an error nothing is imported, so the file can be corrected and uploaded again.
 */
class UserImportController extends Controller
{
    public const COLUMNS = ['staff_id', 'name', 'email', 'phone', 'rank', 'directorate', 'department', 'designation', 'roles'];

    private const MAX_ROWS = 1000;

    public function create(): View
    {
        return view('admin.users.import', [
            'columns' => self::COLUMNS,
            'ranks' => Rank::cases(),
            'roles' => Roles::labels(),
            'directorates' => Directorate::ordered()->with('departments')->get(),
        ]);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['KT10234', 'Musa Ibrahim', 'musa.ibrahim@irs.kt.gov.ng', '08030000000', 'staff', 'DIRA', 'Department A1', 'Revenue Officer', '']);
            fputcsv($out, ['KT10235', 'Amina Sani', 'amina.sani@irs.kt.gov.ng', '', 'director', 'DIRB', '', 'Director', '']);
            fputcsv($out, ['KT10236', 'Hadiza Lawal', 'hadiza.lawal@irs.kt.gov.ng', '', 'staff', 'DIRA', 'Department A2', 'HR Officer', 'hr']);
            fclose($out);
        }, 'ktirs-users-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request): RedirectResponse|View
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
        ]);

        [$rows, $headerError] = $this->readCsv($request->file('file')->getRealPath());
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (count($rows) === 0) {
            return back()->withErrors(['file' => 'The file has no data rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Import at most '.self::MAX_ROWS.' users per file.']);
        }

        $directorates = Directorate::with('departments')->get();
        $errors = [];
        $prepared = [];
        $seenIds = [];
        $seenEmails = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // header is line 1
            [$data, $rowErrors] = $this->prepareRow($row, $directorates);

            if (isset($data['staff_id'])) {
                $key = strtolower($data['staff_id']);
                if (isset($seenIds[$key])) {
                    $rowErrors[] = "staff ID {$data['staff_id']} appears twice in the file (line {$seenIds[$key]})";
                }
                $seenIds[$key] = $line;
            }
            if (isset($data['email'])) {
                if (isset($seenEmails[$data['email']])) {
                    $rowErrors[] = "email {$data['email']} appears twice in the file (line {$seenEmails[$data['email']]})";
                }
                $seenEmails[$data['email']] = $line;
            }

            if ($rowErrors) {
                $errors[$line] = $rowErrors;
            } else {
                $prepared[] = $data;
            }
        }

        if ($errors) {
            return view('admin.users.import-errors', ['errors_by_line' => $errors, 'total' => count($rows)]);
        }

        $created = DB::transaction(function () use ($prepared, $request) {
            $created = [];
            foreach ($prepared as $data) {
                $roles = $data['roles'];
                unset($data['roles']);
                $password = Password::generate();

                $user = new User($data);
                $user->password = $password;
                $user->must_change_password = true;
                $user->is_active = true;
                $user->save();
                if ($roles) {
                    $user->syncRoles($roles);
                }
                $created[] = ['staff_id' => $user->staff_id, 'name' => $user->name, 'email' => $user->email, 'password' => $password];
            }

            activity('admin')->causedBy($request->user())->event('import')
                ->withProperties(['count' => count($created)])->log('Imported users from CSV');

            return $created;
        });

        return redirect()->route('admin.users.import')->with('imported', $created);
    }

    /** @return array{0: array<int, array<string,string>>, 1: ?string} */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        if (! $header) {
            return [[], 'The file is empty.'];
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]); // Excel BOM
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

        $missing = array_diff(['staff_id', 'name', 'email', 'rank'], $header);
        if ($missing) {
            fclose($handle);

            return [[], 'Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected columns.'];
        }

        $rows = [];
        while (($cells = fgetcsv($handle)) !== false) {
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue; // blank line
            }
            $row = [];
            foreach ($header as $i => $column) {
                $row[$column] = trim((string) ($cells[$i] ?? ''));
            }
            $rows[] = $row;
            if (count($rows) > self::MAX_ROWS) {
                break;
            }
        }
        fclose($handle);

        return [$rows, null];
    }

    /** @return array{0: array, 1: string[]} */
    private function prepareRow(array $row, $directorates): array
    {
        $errors = [];

        $rank = $this->parseRank($row['rank'] ?? '');
        if (! $rank) {
            $errors[] = 'rank "'.($row['rank'] ?? '').'" is not one of: ec, ed, director, hod, staff';
        }

        $directorate = null;
        if (($row['directorate'] ?? '') !== '') {
            $needle = strtolower($row['directorate']);
            $directorate = $directorates->first(fn ($d) => strtolower($d->abbreviation) === $needle || strtolower($d->name) === $needle);
            if (! $directorate) {
                $errors[] = 'directorate "'.$row['directorate'].'" not found (use its abbreviation or full name)';
            }
        }

        $department = null;
        if (($row['department'] ?? '') !== '') {
            if (! $directorate) {
                $errors[] = 'a department needs a directorate';
            } else {
                $needle = strtolower($row['department']);
                $department = $directorate->departments->first(fn (Department $d) => strtolower($d->name) === $needle || strtolower((string) $d->abbreviation) === $needle);
                if (! $department) {
                    $errors[] = 'department "'.$row['department'].'" not found in '.$directorate->abbreviation;
                }
            }
        }

        $roles = array_values(array_filter(array_map('trim', preg_split('/[;|]/', strtolower($row['roles'] ?? '')))));
        $badRoles = array_diff($roles, array_keys(Roles::labels()));
        if ($badRoles) {
            $errors[] = 'unknown role(s): '.implode(', ', $badRoles);
        }
        if (in_array(Roles::SUPER_ADMIN, $roles, true)) {
            $errors[] = 'Super Admin cannot be granted by import; set it on the user screen';
        }

        $validator = Validator::make($row, [
            'staff_id' => ['required', 'max:40', 'regex:/^[A-Za-z0-9\/\-_.]+$/', Rule::unique('users', 'staff_id')],
            'name' => ['required', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'designation' => ['nullable', 'max:150'],
        ]);
        foreach ($validator->errors()->all() as $message) {
            $errors[] = lcfirst(rtrim($message, '.'));
        }

        return [[
            'staff_id' => $row['staff_id'] ?? null,
            'name' => $row['name'] ?? null,
            'email' => strtolower($row['email'] ?? ''),
            'phone' => ($row['phone'] ?? '') ?: null,
            'rank' => $rank,
            'directorate_id' => $directorate?->id,
            'department_id' => $department?->id,
            'designation' => ($row['designation'] ?? '') ?: $rank?->label(),
            'roles' => $roles,
        ], $errors];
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
