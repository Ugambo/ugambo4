<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Models\StaffRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Types of leave and their yearly entitlements, kept by HR. */
class LeaveTypeController extends Controller
{
    public function index(): View
    {
        $this->authorize('create', StaffRecord::class);

        return view('hr.leave-types.index', ['types' => LeaveType::orderBy('sort')->orderBy('name')->withCount('records')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', StaffRecord::class);
        $type = LeaveType::create($this->validated($request));
        activity('hr')->causedBy($request->user())->performedOn($type)->event('leave_type_added')->log('Leave type added');

        return back()->with('status', $type->name.' added.');
    }

    public function update(Request $request, LeaveType $leaveType): RedirectResponse
    {
        $this->authorize('create', StaffRecord::class);
        $leaveType->update($this->validated($request, $leaveType));
        activity('hr')->causedBy($request->user())->performedOn($leaveType)->event('leave_type_updated')
            ->withProperties($leaveType->getChanges())->log('Leave type updated');

        return back()->with('status', $leaveType->name.' saved.');
    }

    private function validated(Request $request, ?LeaveType $type = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('leave_types', 'code')->ignore($type)],
            'name' => ['required', 'string', 'max:80'],
            'days_junior' => ['required', 'integer', 'min:0', 'max:366'],
            'days_senior' => ['required', 'integer', 'min:0', 'max:366'],
            'working_days' => ['boolean'],
            'gender' => ['nullable', 'in:male,female'],
            'requires_document' => ['boolean'],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $data['code'] = strtoupper($data['code']);
        foreach (['working_days', 'requires_document', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['sort'] ??= 0;

        return $data;
    }
}
