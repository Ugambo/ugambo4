<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\ExecutiveDirectorate;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** KTIRS Directorates, each led by an Executive Director. */
class ExecutiveDirectorateController extends Controller
{
    public function index(): View
    {
        return view('admin.executive-directorates.index', [
            'directorates' => ExecutiveDirectorate::ordered()->with(['ed', 'departments.head'])->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.executive-directorates.form', $this->formData(new ExecutiveDirectorate(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        ExecutiveDirectorate::create($this->validated($request));

        return redirect()->route('admin.executive-directorates.index')->with('status', 'Directorate created.');
    }

    public function edit(ExecutiveDirectorate $executiveDirectorate): View
    {
        return view('admin.executive-directorates.form', $this->formData($executiveDirectorate));
    }

    public function update(Request $request, ExecutiveDirectorate $executiveDirectorate): RedirectResponse
    {
        $executiveDirectorate->update($this->validated($request, $executiveDirectorate));

        return redirect()->route('admin.executive-directorates.index')->with('status', 'Directorate updated.');
    }

    public function destroy(ExecutiveDirectorate $executiveDirectorate): RedirectResponse
    {
        if ($executiveDirectorate->departments()->exists()) {
            return back()->withErrors(['directorate' => 'Move its departments to another directorate first, or mark it inactive instead.']);
        }
        $executiveDirectorate->delete();

        return redirect()->route('admin.executive-directorates.index')->with('status', 'Directorate archived.');
    }

    private function formData(ExecutiveDirectorate $directorate): array
    {
        return [
            'directorate' => $directorate,
            'eds' => User::active()->ofRank(Rank::ExecutiveDirector)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request, ?ExecutiveDirectorate $directorate = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('executive_directorates', 'name')->ignore($directorate)->withoutTrashed()],
            'abbreviation' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('executive_directorates', 'abbreviation')->ignore($directorate)],
            'description' => ['nullable', 'string', 'max:1000'],
            'ed_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('rank', Rank::ExecutiveDirector->value),
                Rule::unique('executive_directorates', 'ed_user_id')->ignore($directorate)->withoutTrashed()],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ], ['ed_user_id.unique' => 'That Executive Director already leads another directorate.'], ['ed_user_id' => 'Executive Director']);
        $data['abbreviation'] = strtoupper($data['abbreviation']);
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
