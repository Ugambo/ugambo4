<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\StaffRecord;
use App\Services\Hr\AccountProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** ICT: staff registered by HR who have no login yet; create accounts one by one or in bulk. */
class AccountController extends Controller
{
    private const MAX_BATCH = 200;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'directorate' => ['nullable', 'integer'],
        ]);

        return view('admin.accounts.index', [
            'records' => StaffRecord::inService()->whereNull('user_id')
                ->search($filters['q'] ?? null)
                ->when($filters['directorate'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
                ->with('directorate', 'department')->rollOrder()->paginate(50)->withQueryString(),
            'filters' => $filters,
            'directorates' => Directorate::ordered()->get(),
            'created' => session('created_accounts', []),
        ]);
    }

    public function store(Request $request, AccountProvisioner $provisioner): RedirectResponse
    {
        $ids = $request->validate([
            'staff_record_ids' => ['required', 'array', 'max:'.self::MAX_BATCH],
            'staff_record_ids.*' => ['integer'],
        ], ['staff_record_ids.required' => 'Tick at least one staff member.'])['staff_record_ids'];

        $created = DB::transaction(function () use ($ids, $provisioner, $request) {
            $out = [];
            StaffRecord::inService()->whereNull('user_id')->whereIn('id', $ids)->lockForUpdate()->get()
                ->each(function (StaffRecord $staff) use ($provisioner, $request, &$out) {
                    [$user, $password] = $provisioner->create($staff, $request->user());
                    $out[] = ['staff_id' => $user->staff_id, 'name' => $user->name, 'email' => $user->email, 'password' => $password];
                });

            return $out;
        });

        return redirect()->route('admin.accounts.index')
            ->with('created_accounts', $created)
            ->with('status', count($created).' account(s) created. Copy or print the temporary passwords now: they are not shown again.');
    }
}
