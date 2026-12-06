<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Units below a Department: HQ units, Area Revenue Offices and their desks ("departments" table). */
class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $directorateId = $request->integer('directorate') ?: null;

        return view('admin.departments.index', [
            'departments' => Department::with(['directorate', 'head', 'parent'])->withCount('users')
                ->when($directorateId, fn ($q) => $q->where('directorate_id', $directorateId))
                ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
                ->orderBy(Directorate::select('sort_order')->whereColumn('directorates.id', 'departments.directorate_id'))
                ->orderBy('name')->get(),
            'types' => Department::TYPES,
            'directorates' => Directorate::ordered()->get(),
            'directorateId' => $directorateId,
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.departments.form', $this->formData(new Department([
            'is_active' => true, 'type' => $request->input('type', 'unit'), 'directorate_id' => $request->integer('directorate') ?: null,
            'parent_id' => $request->integer('parent') ?: null,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        Department::create($this->validated($request));

        return redirect()->route('admin.departments.index')->with('status', 'Unit created.');
    }

    public function edit(Department $department): View
    {
        return view('admin.departments.form', $this->formData($department));
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $data = $this->validated($request, $department);

        if ((int) $data['directorate_id'] !== (int) $department->directorate_id && $department->users()->exists()) {
            throw ValidationException::withMessages(['directorate_id' => 'Staff are posted to this unit. Move them first, or create a new unit in the other department.']);
        }

        $department->update($data);

        return redirect()->route('admin.departments.index')->with('status', 'Unit updated.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        if ($department->users()->exists() || $department->children()->exists()) {
            return back()->withErrors(['department' => 'Move its staff and desks first, or mark it inactive instead.']);
        }
        $department->delete();

        return redirect()->route('admin.departments.index')->with('status', 'Unit archived.');
    }

    private function formData(Department $department): array
    {
        return [
            'department' => $department,
            'directorates' => Directorate::ordered()->get(),
            'users' => User::active()->with('directorate')->orderBy('name')->get(),
            'types' => Department::TYPES,
            'offices' => Department::where('type', 'area_office')->whereKeyNot($department->id ?? 0)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'directorate_id' => ['required', 'integer', 'exists:directorates,id'],
            'name' => ['required', 'string', 'max:150',
                Rule::unique('departments', 'name')->where('directorate_id', (int) $request->input('directorate_id'))->ignore($department)],
            'abbreviation' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/'],
            'type' => ['required', Rule::in(array_keys(Department::TYPES))],
            'parent_id' => ['nullable', 'required_if:type,desk', 'integer', Rule::exists('departments', 'id')->where('type', 'area_office')],
            'location' => ['nullable', 'string', 'max:255'],
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_active' => ['boolean'],
        ], ['parent_id.required_if' => 'Choose the Area Revenue Office this desk belongs to.'],
            ['directorate_id' => 'department', 'parent_id' => 'Area Revenue Office', 'head_user_id' => 'head']);

        if ($data['type'] !== 'desk') {
            $data['parent_id'] = null;
        } elseif ($parent = Department::find($data['parent_id'])) {
            $data['directorate_id'] = $parent->directorate_id; // a desk belongs to its office's department
        }
        if (! empty($data['head_user_id'])) {
            $head = User::find($data['head_user_id']);
            if ((int) $head->directorate_id !== (int) $data['directorate_id']) {
                throw ValidationException::withMessages(['head_user_id' => 'The head must be posted to the same department.']);
            }
        }
        $data['abbreviation'] = isset($data['abbreviation']) ? strtoupper($data['abbreviation']) : null;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
