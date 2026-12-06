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

class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $directorateId = $request->integer('directorate') ?: null;

        return view('admin.departments.index', [
            'departments' => Department::with(['directorate', 'head'])->withCount('users')
                ->when($directorateId, fn ($q) => $q->where('directorate_id', $directorateId))
                ->orderBy(Directorate::select('sort_order')->whereColumn('directorates.id', 'departments.directorate_id'))
                ->orderBy('name')->get(),
            'directorates' => Directorate::ordered()->get(),
            'directorateId' => $directorateId,
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.departments.form', $this->formData(new Department([
            'is_active' => true, 'type' => 'department', 'directorate_id' => $request->integer('directorate') ?: null,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        Department::create($this->validated($request));

        return redirect()->route('admin.departments.index')->with('status', 'Department/unit created.');
    }

    public function edit(Department $department): View
    {
        return view('admin.departments.form', $this->formData($department));
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $data = $this->validated($request, $department);

        if ((int) $data['directorate_id'] !== (int) $department->directorate_id && $department->users()->exists()) {
            throw ValidationException::withMessages(['directorate_id' => 'Staff are posted to this department. Move them first, or create a new department in the other directorate.']);
        }

        $department->update($data);

        return redirect()->route('admin.departments.index')->with('status', 'Department/unit updated.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        if ($department->users()->exists()) {
            return back()->withErrors(['department' => 'Move its staff first, or mark it inactive instead.']);
        }
        $department->delete();

        return redirect()->route('admin.departments.index')->with('status', 'Department/unit archived.');
    }

    private function formData(Department $department): array
    {
        return [
            'department' => $department,
            'directorates' => Directorate::ordered()->get(),
            'users' => User::active()->with('directorate')->orderBy('name')->get(),
            'types' => Department::TYPES,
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
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_active' => ['boolean'],
        ]);

        if (! empty($data['head_user_id'])) {
            $head = User::find($data['head_user_id']);
            if ((int) $head->directorate_id !== (int) $data['directorate_id']) {
                throw ValidationException::withMessages(['head_user_id' => 'The head must be a member of the same directorate.']);
            }
        }
        $data['abbreviation'] = isset($data['abbreviation']) ? strtoupper($data['abbreviation']) : null;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
