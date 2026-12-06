<?php

namespace App\Http\Controllers;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\User;
use Illuminate\View\View;

/** The organisation chart: Directorates, Departments, units and Area Revenue Offices, with who heads them. */
class OrganisationController extends Controller
{
    public function __invoke(): View
    {
        $staff = User::active()->selectRaw('directorate_id, count(*) as n')->groupBy('directorate_id')->pluck('n', 'directorate_id');
        $unitStaff = User::active()->selectRaw('department_id, count(*) as n')->whereNotNull('department_id')->groupBy('department_id')->pluck('n', 'department_id');
        $units = Department::active()->with('head')->orderBy('name')->get();

        return view('organisation.index', [
            'ec' => User::active()->ofRank(Rank::ExecutiveChairman)->first(),
            'ecUnits' => Directorate::active()->whereNull('executive_directorate_id')->whereNull('supervising_ed_id')->with('head')->ordered()->get(),
            'directorates' => ExecutiveDirectorate::active()->ordered()->with(['ed', 'departments' => fn ($q) => $q->active()->with('head')])->get(),
            'others' => Directorate::active()->whereNull('executive_directorate_id')->whereNotNull('supervising_ed_id')->with('head', 'supervisingEd')->ordered()->get(),
            'unitsByDept' => $units->whereNull('parent_id')->groupBy('directorate_id'),
            'desksByOffice' => $units->whereNotNull('parent_id')->groupBy('parent_id'),
            'staff' => $staff,
            'unitStaff' => $unitStaff,
        ]);
    }
}
