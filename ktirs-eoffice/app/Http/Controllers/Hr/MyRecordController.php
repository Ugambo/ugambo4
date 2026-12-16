<?php

namespace App\Http\Controllers\Hr;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\LeaveType;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Self-service: a staff member's own HR record, leave balances and applications. */
class MyRecordController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $staff = $user->staffRecord()->with([
            'directorate', 'department', 'nextOfKin', 'qualifications', 'history',
            'postings.toDirectorate', 'postings.toDepartment', 'postings.fromDirectorate', 'postings.fromDepartment',
            'leaveRecords.type', 'leaveRecords.document',
        ])->first();

        $year = (int) now()->year;

        return view('hr.my-record', [
            'staff' => $staff,
            'year' => $year,
            'balances' => $staff ? LeaveType::active()->get()->filter(fn ($t) => $t->allows($staff))->map(fn ($t) => [
                'type' => $t,
                'entitlement' => $t->entitlementFor($staff),
                'taken' => $staff->leaveTaken($t, $year),
                'balance' => $staff->leaveBalance($t, $year),
            ]) : collect(),
            'confirmations' => $staff ? $staff->confirmations()->whereNotNull('decision')->get() : collect(),
            'confirmationRunning' => $staff && $staff->confirmations()->open()->exists(),
            'applications' => Document::where('created_by', $user->id)
                ->whereIn('type', [DocumentType::LeaveApplication->value, DocumentType::HrRequest->value])
                ->where('status', '!=', 'draft')->with('holder')->latest('sent_at')->limit(15)->get(),
        ]);
    }
}
