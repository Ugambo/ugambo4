<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Hr\AccountProvisioner;
use App\Support\Password;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'directorate' => ['nullable', 'integer'],
            'rank' => ['nullable', new Enum(Rank::class)],
            'role' => ['nullable', Rule::in(array_keys(Roles::labels()))],
            'status' => ['nullable', 'in:active,inactive,first_sign_in'],
            'hr' => ['nullable', 'in:missing'],
        ]);

        $users = User::query()
            ->with(['directorate', 'department', 'roles', 'staffRecord'])
            ->when(($filters['hr'] ?? null) === 'missing', fn ($q) => $q->whereDoesntHave('staffRecord'))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('staff_id', 'like', "%{$term}%")
                    ->orWhere('designation', 'like', "%{$term}%"));
            })
            ->when($filters['directorate'] ?? null, fn ($q, $id) => $q->where('directorate_id', $id))
            ->when($filters['rank'] ?? null, fn ($q, $rank) => $q->where('rank', $rank))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->role($role))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when(($filters['status'] ?? null) === 'first_sign_in', fn ($q) => $q->where('must_change_password', true))
            ->orderByRaw("CASE rank WHEN 'ec' THEN 1 WHEN 'ed' THEN 2 WHEN 'director' THEN 3 WHEN 'hod' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $filters,
            'directorates' => Directorate::ordered()->get(),
            'missingHr' => User::whereDoesntHave('staffRecord')->count(),
            'awaitingAccounts' => StaffRecord::inService()->whereNull('user_id')->count(),
        ]);
    }

    /** A login is always made from an HR record (Admin → Staff without accounts, or a record's page). */
    public function create(Request $request): View|RedirectResponse
    {
        $staff = StaffRecord::inService()->whereNull('user_id')->with('directorate', 'department')->find((int) $request->query('staff'));
        if (! $staff) {
            return redirect()->route('admin.accounts.index')
                ->with('status', 'Choose the staff member first: every login is created from their HR record.');
        }

        return view('admin.users.form', $this->formData(new User([
            'staff_id' => $staff->file_number, 'name' => $staff->displayName(), 'email' => $staff->email, 'phone' => $staff->phone,
            'rank' => $staff->rank, 'designation' => $staff->designation, 'directorate_id' => $staff->directorate_id,
            'department_id' => $staff->department_id, 'is_active' => true, 'email_notifications' => true,
        ]), $staff));
    }

    public function store(Request $request, AccountProvisioner $provisioner): RedirectResponse
    {
        $staffId = (int) $request->validate(['staff_record_id' => ['required', 'integer']])['staff_record_id'];
        $staff = StaffRecord::inService()->whereNull('user_id')->find($staffId);
        if (! $staff) {
            throw ValidationException::withMessages(['staff_record_id' => 'That staff record already has an account, or is not in service.']);
        }
        $data = $this->validatedAccess($request);

        [$user, $password] = DB::transaction(function () use ($provisioner, $staff, $data, $request) {
            [$user, $password] = $provisioner->create($staff, $request->user(), $data['email'] ?? null, $data['email_notifications']);
            $this->syncAccess($request, $user);

            return [$user, $password];
        });

        return redirect()->route('admin.users.show', $user)->with('temporary_password', $password);
    }

    /** Links an older account (made before HR records) to its staff record. HR's details then apply. */
    public function linkStaff(Request $request, User $user): RedirectResponse
    {
        abort_if($user->staffRecord()->exists(), 422, 'This account is already linked to an HR record.');
        $staffId = (int) $request->validate(['staff_record_id' => ['required', 'integer']])['staff_record_id'];
        $staff = StaffRecord::whereNull('user_id')->findOrFail($staffId);

        DB::transaction(function () use ($staff, $user, $request) {
            $staff->user_id = $user->id;
            $staff->save(); // pushes name, staff ID, rank and posting to the account
            activity('admin')->causedBy($request->user())->performedOn($user)->event('linked_staff_record')
                ->withProperties(['file_number' => $staff->file_number])->log('Linked to HR record');
        });

        return redirect()->route('admin.users.show', $user)->with('status', 'Linked to HR record '.$staff->file_number.'. Name, staff ID, rank and posting now come from HR.');
    }

    public function show(User $user): View
    {
        $user->load('directorate', 'department', 'roles', 'permissions', 'delegationsGiven.delegate', 'delegationsReceived.principal', 'staffRecord');

        return view('admin.users.show', [
            'user' => $user,
            'unlinkedRecords' => $user->staffRecord ? collect() : StaffRecord::whereNull('user_id')->orderBy('surname')->get(['id', 'file_number', 'surname', 'first_name']),
        ]);
    }

    public function edit(User $user): View
    {
        $user->load('staffRecord.directorate', 'staffRecord.department');

        return view('admin.users.form', $this->formData($user, $user->staffRecord));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $staff = $user->staffRecord;
        // HR keeps name, staff ID, rank, designation, posting and phone for linked accounts
        $data = $staff ? $this->validatedAccess($request, $user) : $this->validated($request, $user);
        if ($staff && $request->boolean('is_active') && ! $staff->status->allowsLogin()) {
            throw ValidationException::withMessages(['is_active' => 'HR has this person as "'.$staff->status->label().'". HR must return them to service first.']);
        }

        if ($user->is($request->user()) && ! in_array(Roles::SUPER_ADMIN, $request->input('roles', []), true)) {
            throw ValidationException::withMessages(['roles' => 'You cannot remove your own Super Admin role.']);
        }
        if ($user->is($request->user()) && ! $request->boolean('is_active')) {
            throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
        }

        $user->update($data);
        $this->syncAccess($request, $user);

        return redirect()->route('admin.users.show', $user)->with('status', 'User updated.');
    }

    /** Deactivate or reactivate. Accounts are never deleted, so their history stays intact. */
    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['is_active' => 'You cannot deactivate your own account.']);
        }

        if (! $user->is_active && $user->staffRecord && ! $user->staffRecord->status->allowsLogin()) {
            return back()->withErrors(['is_active' => 'HR has this person as "'.$user->staffRecord->status->label().'". HR must return them to service first.']);
        }
        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('status', $user->is_active ? 'Account reactivated.' : 'Account deactivated. The user can no longer sign in; their records are kept.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $password = Password::generate();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

        activity('admin')->causedBy($request->user())->performedOn($user)
            ->event('password_reset')->log('Issued a temporary password');

        return redirect()->route('admin.users.show', $user)->with('temporary_password', $password);
    }

    // ------------------------------------------------------------------------

    private function formData(User $user, ?StaffRecord $staff = null): array
    {
        return [
            'user' => $user,
            'staff' => $staff,
            'directorates' => Directorate::ordered()->with('departments')->get(),
            'ranks' => Rank::options(),
            'roles' => Roles::labels(),
            'userRoles' => $user->exists ? $user->getRoleNames()->all() : [],
            'principals' => User::active()->whereIn('rank', [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value])
                ->whereKeyNot($user->id ?? 0)->orderBy('rank')->orderBy('name')->get(),
            'canAuditConfidential' => $user->exists && $user->hasDirectPermission(Roles::AUDIT_CONFIDENTIAL),
        ];
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'staff_id' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/\-_.]+$/', Rule::unique('users', 'staff_id')->ignore($user)],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'rank' => ['required', new Enum(Rank::class)],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'designation' => ['nullable', 'string', 'max:150'],
            'is_active' => ['boolean'],
            'email_notifications' => ['boolean'],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::in(array_keys(Roles::labels()))],
            'audit_confidential' => ['boolean'],
        ]);

        if (! empty($data['department_id'])) {
            $department = Department::find($data['department_id']);
            if ((int) $department->directorate_id !== (int) ($data['directorate_id'] ?? 0)) {
                throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected directorate.']);
            }
        }

        $data['is_active'] = $request->boolean('is_active');
        $data['email_notifications'] = $request->boolean('email_notifications');
        $data['email'] = strtolower($data['email']);
        unset($data['roles'], $data['audit_confidential']);

        return $data;
    }

    /** The fields ICT sets on an account linked to an HR record. */
    private function validatedAccess(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'email' => ['nullable', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($user)],
            'is_active' => ['boolean'],
            'email_notifications' => ['boolean'],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::in(array_keys(Roles::labels()))],
            'audit_confidential' => ['boolean'],
        ], [], ['email' => 'login email']);

        $data['email'] = isset($data['email']) ? strtolower($data['email']) : null;
        $data['is_active'] = $request->boolean('is_active');
        $data['email_notifications'] = $request->boolean('email_notifications');
        unset($data['roles'], $data['audit_confidential']);

        return $data;
    }

    private function syncAccess(Request $request, User $user): void
    {
        $paTo = $request->validate([
            'pa_to_id' => ['nullable', 'integer', Rule::notIn([$user->id]), Rule::exists('users', 'id')
                ->whereIn('rank', [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value])->where('is_active', true)],
        ], ['pa_to_id.exists' => 'A P.A. serves the Executive Chairman or an Executive Director.'])['pa_to_id'] ?? null;
        if ((int) $paTo !== (int) $user->pa_to_id) {
            $user->forceFill(['pa_to_id' => $paTo])->save();
            activity('admin')->causedBy($request->user())->performedOn($user)->event('pa_changed')
                ->withProperties(['pa_to' => $paTo ? User::find($paTo)?->name : null])->log($paTo ? 'Made P.A.' : 'No longer a P.A.');
        }

        $before = [$user->getRoleNames()->sort()->values()->all(), $user->hasDirectPermission(Roles::AUDIT_CONFIDENTIAL)];

        $user->syncRoles($request->input('roles', []));

        if ($request->boolean('audit_confidential')) {
            $user->givePermissionTo(Roles::AUDIT_CONFIDENTIAL);
        } elseif ($user->hasDirectPermission(Roles::AUDIT_CONFIDENTIAL)) {
            $user->revokePermissionTo(Roles::AUDIT_CONFIDENTIAL);
        }

        $user->unsetRelation('roles')->unsetRelation('permissions');
        $after = [$user->getRoleNames()->sort()->values()->all(), $user->hasDirectPermission(Roles::AUDIT_CONFIDENTIAL)];
        if ($before === $after) {
            return;
        }

        activity('admin')->causedBy($request->user())->performedOn($user)->event('access_changed')
            ->withProperties([
                'roles' => $user->getRoleNames()->all(),
                'audit_confidential' => $user->hasDirectPermission(Roles::AUDIT_CONFIDENTIAL),
            ])->log('Set roles and special permissions');
    }
}
