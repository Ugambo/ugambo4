<?php

namespace App\Services\Organisation;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Loads or updates the organisation structure from rows of
 * level, code, name, parent_code, location, sort_order, active.
 * Rows are matched by code: existing ones are updated, new ones created.
 * Everything is checked first; nothing changes if any row has a problem.
 * Heads are not set here: they follow postings (HR) or Admin.
 */
class StructureImporter
{
    public const LEVELS = [
        'directorate' => 'Directorate (led by an ED)',
        'department' => 'Department (led by a Director)',
        'unit' => 'Unit at headquarters',
        'area_office' => 'Area Revenue Office',
        'desk' => 'Desk in an Area Revenue Office',
    ];

    public const COLUMNS = ['level', 'code', 'name', 'parent_code', 'location', 'sort_order', 'active'];

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array{errors: array<int, string[]>, created: int, updated: int}
     */
    public function import(array $rows, User $by): array
    {
        $errors = [];
        $levelOf = [];   // code => level, from the file
        $order = array_flip(array_keys(self::LEVELS));
        foreach ($rows as $i => $row) {
            $level = strtolower(trim($row['level'] ?? ''));
            $code = strtoupper(trim($row['code'] ?? ''));
            $line = $i + 2;
            if (! isset(self::LEVELS[$level])) {
                $errors[$line][] = 'level must be one of: '.implode(', ', array_keys(self::LEVELS));
            }
            if (! preg_match('/^[A-Z0-9\-]{1,20}$/', $code)) {
                $errors[$line][] = 'code is required: up to 20 letters, numbers or hyphens';
            } elseif (isset($levelOf[$code])) {
                $errors[$line][] = "code {$code} appears twice in the file";
            }
            if (trim($row['name'] ?? '') === '') {
                $errors[$line][] = 'name is required';
            }
            $levelOf[$code] = $level;
        }

        // Parents: in the file or already in the system, at the right level
        $wanted = ['department' => ['directorate'], 'unit' => ['department'], 'area_office' => ['department'], 'desk' => ['area_office']];
        foreach ($rows as $i => $row) {
            $level = strtolower(trim($row['level'] ?? ''));
            $parent = strtoupper(trim($row['parent_code'] ?? ''));
            $line = $i + 2;
            if ($level === 'directorate' || ! isset(self::LEVELS[$level])) {
                continue;
            }
            if ($parent === '') {
                if ($level !== 'department') {
                    $errors[$line][] = 'parent_code is required for a '.str_replace('_', ' ', $level);
                }

                continue; // a department with no parent belongs to the EC's office
            }
            $parentLevel = $levelOf[$parent] ?? $this->existingLevel($parent, $wanted[$level][0]);
            if ($parentLevel !== $wanted[$level][0]) {
                $errors[$line][] = "parent_code {$parent} must be the code of a ".str_replace('_', ' ', $wanted[$level][0]);
            }
        }
        if ($errors) {
            ksort($errors);

            return ['errors' => $errors, 'created' => 0, 'updated' => 0];
        }

        $sorted = collect($rows)->sortBy(fn ($r) => $order[strtolower(trim($r['level']))])->values();
        $created = 0;
        $updated = 0;
        DB::transaction(function () use ($sorted, &$created, &$updated, &$errors, $by) {
            foreach ($sorted as $row) {
                $level = strtolower(trim($row['level']));
                $code = strtoupper(trim($row['code']));
                $parent = strtoupper(trim($row['parent_code'] ?? ''));
                $base = ['name' => trim($row['name'])];
                if (($row['sort_order'] ?? '') !== '') {
                    $base['sort_order'] = (int) $row['sort_order'];
                }
                if (($row['active'] ?? '') !== '') {
                    $base['is_active'] = ! in_array(strtolower(trim($row['active'])), ['0', 'no', 'n', 'false', 'inactive'], true);
                }

                $model = match ($level) {
                    'directorate' => ExecutiveDirectorate::firstOrNew(['abbreviation' => $code])->fill($base),
                    'department' => Directorate::firstOrNew(['abbreviation' => $code])->fill($base + [
                        'executive_directorate_id' => $parent ? ExecutiveDirectorate::where('abbreviation', $parent)->value('id') : null]),
                    default => $this->unit($level, $code, $parent, $base + ['location' => trim($row['location'] ?? '') ?: null]),
                };
                if ($model instanceof Department && $model->exists && $model->isDirty('directorate_id') && $model->users()->exists()) {
                    throw new \RuntimeException("Staff are posted to {$model->name}: move them before moving it to another department.");
                }
                $model->exists ? ($model->isDirty() && ++$updated) : ++$created;
                $model->save();
            }
            activity('admin')->causedBy($by)->event('import')->withProperties(['created' => $created, 'updated' => $updated])
                ->log('Imported the organisation structure from CSV');
        });

        return ['errors' => [], 'created' => $created, 'updated' => $updated];
    }

    private function unit(string $level, string $code, string $parent, array $data): Department
    {
        $unit = Department::firstOrNew(['abbreviation' => $code]);
        if ($level === 'desk') {
            $office = Department::where('abbreviation', $parent)->where('type', 'area_office')->firstOrFail();
            $data += ['parent_id' => $office->id, 'directorate_id' => $office->directorate_id];
        } else {
            $data += ['parent_id' => null, 'directorate_id' => Directorate::where('abbreviation', $parent)->value('id')];
        }

        return $unit->fill($data + ['type' => $level]);
    }

    private function existingLevel(string $code, string $expected): ?string
    {
        return match ($expected) {
            'directorate' => ExecutiveDirectorate::where('abbreviation', $code)->exists() ? 'directorate' : null,
            'department' => Directorate::where('abbreviation', $code)->exists() ? 'department' : null,
            'area_office' => Department::where('abbreviation', $code)->where('type', 'area_office')->exists() ? 'area_office' : null,
            default => null,
        };
    }

    /** The current structure as rows, for download and re-import. @return array<int, string[]> */
    public function export(): array
    {
        $rows = [];
        foreach (ExecutiveDirectorate::ordered()->get() as $e) {
            $rows[] = ['directorate', $e->abbreviation, $e->name, '', '', (string) $e->sort_order, $e->is_active ? 'yes' : 'no'];
        }
        foreach (Directorate::with('executiveDirectorate')->ordered()->get() as $d) {
            $rows[] = ['department', $d->abbreviation, $d->name, $d->executiveDirectorate?->abbreviation ?? '', '', (string) $d->sort_order, $d->is_active ? 'yes' : 'no'];
        }
        $units = Department::with('directorate', 'parent')->orderByRaw("case type when 'desk' then 1 else 0 end")->orderBy('name')->get();
        foreach ($units as $u) {
            if (! $u->abbreviation) {
                continue; // units without a code cannot be matched on re-import
            }
            $parent = $u->type === 'desk' ? $u->parent?->abbreviation : $u->directorate?->abbreviation;
            $rows[] = [$u->type, $u->abbreviation, $u->name, (string) $parent, (string) $u->location, '', $u->is_active ? 'yes' : 'no'];
        }

        return $rows;
    }
}
