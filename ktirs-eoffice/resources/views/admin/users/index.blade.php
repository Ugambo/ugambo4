<x-app-layout title="Users">
    <x-slot name="header">Users</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">{{ $users->total() }} {{ Str::plural('user', $users->total()) }}. Accounts are deactivated, never deleted, so their history is kept.
            @if($missingHr)<a href="{{ route('admin.users.index', ['hr' => 'missing']) }}" class="ml-1 font-medium text-gold-800 underline">{{ $missingHr }} without an HR record</a>.@endif</p>
        <a href="{{ route('admin.accounts.index') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New login ({{ $awaitingAccounts }} staff waiting)</a>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
        <div class="lg:col-span-2">
            <label for="q" class="form-label">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Name, email, staff ID, designation">
        </div>
        <div>
            <label for="directorate" class="form-label">Directorate</label>
            <select id="directorate" name="directorate" class="form-input">
                <option value="">All</option>
                @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }} — {{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="rank" class="form-label">Rank</label>
            <select id="rank" name="rank" class="form-input">
                <option value="">All</option>
                @foreach(\App\Enums\Rank::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['rank'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="role" class="form-label">Role</label>
            <select id="role" name="role" class="form-input">
                <option value="">All</option>
                @foreach(\App\Support\Roles::labels() as $v => $l)<option value="{{ $v }}" @selected(($filters['role'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">
                <option value="">All</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Deactivated</option>
                <option value="first_sign_in" @selected(($filters['status'] ?? '') === 'first_sign_in')>Must change password</option>
            </select>
        </div>
        <div class="flex items-end gap-2 lg:col-span-6">
            <button class="btn-primary">Filter</button>
            <a href="{{ route('admin.users.index') }}" class="btn-secondary">Clear</a>
            @if(($filters['hr'] ?? null) === 'missing')<input type="hidden" name="hr" value="missing"><span class="self-center text-sm text-gold-800">Showing accounts without an HR record</span>@endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Name</th><th class="hidden md:table-cell">Staff ID</th><th>Rank</th><th class="hidden lg:table-cell">Directorate / Dept</th><th class="hidden lg:table-cell">Roles</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($users as $u)
                <tr>
                    <td>
                        <a href="{{ route('admin.users.show', $u) }}" class="font-medium text-brand-800 hover:underline">{{ $u->name }}</a>
                        <div class="text-xs text-gray-500">{{ $u->designation }}</div>
                        <div class="text-xs text-gray-400 md:hidden">{{ $u->staff_id }}</div>
                    </td>
                    <td class="hidden md:table-cell">{{ $u->staff_id }}</td>
                    <td>{{ $u->rank->shortLabel() }}</td>
                    <td class="hidden lg:table-cell">{{ $u->directorate?->abbreviation ?? '—' }}@if($u->department)<div class="text-xs text-gray-500">{{ $u->department->name }}</div>@endif</td>
                    <td class="hidden lg:table-cell text-xs">{{ $u->roles->map(fn ($r) => \App\Support\Roles::label($r->name))->join(', ') ?: '—' }}</td>
                    <td>
                        <x-status-badge :active="$u->is_active" off="Deactivated" />
                        @unless($u->staffRecord)<div class="mt-1 text-[11px] text-gold-700">No HR record</div>@endunless
                        @if($u->is_active && $u->must_change_password)<div class="mt-1 text-[11px] text-gold-700">Must change password</div>@endif
                    </td>
                    <td class="text-right"><a href="{{ route('admin.users.edit', $u) }}" class="text-sm text-brand-700 hover:underline">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No users match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</x-app-layout>
