<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use App\Support\Password;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ]);

        $users = User::query()
            ->with(['directorate', 'department', 'roles'])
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
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', $this->formData(new User(['rank' => Rank::Staff, 'is_active' => true, 'email_notifications' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $password = Password::generate();

        $user = new User($data);
        $user->password = $password;
        $user->must_change_password = true;
        $user->save();

        $this->syncAccess($request, $user);

        return redirect()->route('admin.users.show', $user)->with('temporary_password', $password);
    }

    public function show(User $user): View
    {
        $user->load('directorate', 'department', 'roles', 'permissions', 'delegationsGiven.delegate', 'delegationsReceived.principal');

        return view('admin.users.show', ['user' => $user]);
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', $this->formData($user));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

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

    private function formData(User $user): array
    {
        return [
            'user' => $user,
            'directorates' => Directorate::ordered()->with('departments')->get(),
            'ranks' => Rank::options(),
            'roles' => Roles::labels(),
            'userRoles' => $user->exists ? $user->getRoleNames()->all() : [],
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

    private function syncAccess(Request $request, User $user): void
    {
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
