<?php

namespace App\Http\Controllers\Revenue;

use App\Enums\TaxCategory;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\TaxHead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Revenue Accounting keeps the list of tax heads and of the offices that send returns. */
class RevenueSetupController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canManageRevenue(), 403);

        return view('revenue.setup', [
            'heads' => TaxHead::ordered()->get(),
            'centres' => RevenueCentre::with('directorate', 'unit')->ordered()->get(),
            'categories' => TaxCategory::options(),
            'departments' => Directorate::active()->orderBy('name')->get(['id', 'name', 'abbreviation']),
            'offices' => Department::where('type', 'area_office')->orderBy('name')->get(['id', 'name', 'abbreviation']),
        ]);
    }

    public function storeHead(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageRevenue(), 403);
        $data = $this->headData($request);
        TaxHead::create($data + ['sort_order' => (int) TaxHead::max('sort_order') + 1]);

        return redirect()->route('revenue.setup')->with('status', 'Tax head added.');
    }

    public function updateHead(Request $request, TaxHead $taxHead): RedirectResponse
    {
        abort_unless($request->user()->canManageRevenue(), 403);
        $taxHead->update($this->headData($request, $taxHead));

        return redirect()->route('revenue.setup')->with('status', 'Tax head saved.');
    }

    public function storeCentre(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageRevenue(), 403);
        RevenueCentre::create($this->centreData($request) + ['sort_order' => (int) RevenueCentre::max('sort_order') + 1]);

        return redirect()->route('revenue.setup')->with('status', 'Office added.');
    }

    public function updateCentre(Request $request, RevenueCentre $centre): RedirectResponse
    {
        abort_unless($request->user()->canManageRevenue(), 403);
        $centre->update($this->centreData($request, $centre));

        return redirect()->route('revenue.setup')->with('status', 'Office saved.');
    }

    private function headData(Request $request, ?TaxHead $head = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12', 'alpha_dash', Rule::unique('tax_heads', 'code')->ignore($head)],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::enum(TaxCategory::class)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return $data + ['is_active' => $request->boolean('is_active')];
    }

    private function centreData(Request $request, ?RevenueCentre $centre = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('revenue_centres', 'code')->ignore($centre)],
            'name' => ['required', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('type', 'area_office'), Rule::unique('revenue_centres', 'department_id')->ignore($centre)],
            'directorate_id' => ['required_without:department_id', 'nullable', 'integer', 'exists:directorates,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], ['department_id.unique' => 'That area office already sends its own return.', 'directorate_id.required_without' => 'Choose the department, or the area office.']);
        if ($data['department_id'] ?? null) {
            // An area office reports under the department that holds it (Field Operations)
            $data['directorate_id'] = Department::find($data['department_id'])->directorate_id;
        }

        return $data + ['is_active' => $request->boolean('is_active')];
    }
}
