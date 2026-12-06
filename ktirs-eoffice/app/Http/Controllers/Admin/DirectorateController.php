<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DirectorateController extends Controller
{
    public function index(): View
    {
        return view('admin.directorates.index', [
            'directorates' => Directorate::ordered()->with(['head', 'supervisingEd'])->withCount(['departments', 'users'])->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.directorates.form', $this->formData(new Directorate(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        Directorate::create($this->validated($request));

        return redirect()->route('admin.directorates.index')->with('status', 'Directorate created.');
    }

    public function edit(Directorate $directorate): View
    {
        return view('admin.directorates.form', $this->formData($directorate));
    }

    public function update(Request $request, Directorate $directorate): RedirectResponse
    {
        $directorate->update($this->validated($request, $directorate));

        return redirect()->route('admin.directorates.index')->with('status', 'Directorate updated.');
    }

    /** Archive (soft delete). Only allowed when nobody and no department is attached. */
    public function destroy(Directorate $directorate): RedirectResponse
    {
        if ($directorate->users()->exists() || $directorate->departments()->exists()) {
            return back()->withErrors(['directorate' => 'Move its staff and departments first, or mark it inactive instead.']);
        }
        $directorate->delete();

        return redirect()->route('admin.directorates.index')->with('status', 'Directorate archived.');
    }

    private function formData(Directorate $directorate): array
    {
        return [
            'directorate' => $directorate,
            'directors' => User::active()->ofRank(Rank::Director)->orderBy('name')->get(),
            'eds' => User::active()->ofRank(Rank::ExecutiveDirector)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request, ?Directorate $directorate = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('directorates', 'name')->ignore($directorate)->withoutTrashed()],
            'abbreviation' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('directorates', 'abbreviation')->ignore($directorate)],
            'description' => ['nullable', 'string', 'max:1000'],
            'head_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('rank', Rank::Director->value)],
            'supervising_ed_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('rank', Rank::ExecutiveDirector->value)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ]);
        $data['abbreviation'] = strtoupper($data['abbreviation']);
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
