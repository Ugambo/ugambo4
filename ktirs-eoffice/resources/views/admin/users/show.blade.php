<x-app-layout :title="$user->name">
    <x-slot name="header">{{ $user->name }}</x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @if(session('temporary_password'))
            <div class="rounded-md border-2 border-gold-400 bg-gold-50 p-4" role="alert">
                <p class="font-semibold text-gold-900">Temporary password (shown only once)</p>
                <p class="mt-2 font-mono text-2xl tracking-wider text-gray-900 select-all">{{ session('temporary_password') }}</p>
                <p class="mt-2 text-sm text-gold-900">Give it to {{ $user->name }} in person or by phone. They sign in with staff ID <strong>{{ $user->staff_id }}</strong> or their email, and must choose a new password straight away.</p>
            </div>
        @endif

        <div class="card">
            <div class="card-header">
                <div class="flex items-center gap-2"><h2 class="font-semibold">Details</h2><x-status-badge :active="$user->is_active" off="Deactivated" /></div>
                <a href="{{ route('admin.users.edit', $user) }}" class="btn-secondary btn-sm">Edit</a>
            </div>
            <dl class="card-body grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Staff ID</dt><dd class="font-medium">{{ $user->staff_id }}</dd></div>
                <div><dt class="text-gray-500">Login email</dt><dd class="font-medium">{{ $user->email ?: '— (signs in with staff ID)' }}</dd></div>
                <div><dt class="text-gray-500">Phone</dt><dd class="font-medium">{{ $user->phone ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Rank</dt><dd class="font-medium">{{ $user->rank->label() }}</dd></div>
                <div><dt class="text-gray-500">Designation</dt><dd class="font-medium">{{ $user->designation ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Department / Unit</dt><dd class="font-medium">{{ $user->directorate?->name ?? '—' }}{{ $user->department ? ' / '.$user->department->name : '' }}</dd></div>
                @if($user->paTo)<div><dt class="text-gray-500">P.A. to</dt><dd class="font-medium">{{ $user->paTo->name }}</dd></div>@endif
                <div><dt class="text-gray-500">Roles</dt><dd class="font-medium">{{ $user->roles->map(fn ($r) => \App\Support\Roles::label($r->name))->join(', ') ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Confidential audit permission</dt><dd class="font-medium">{{ $user->hasDirectPermission(\App\Support\Roles::AUDIT_CONFIDENTIAL) ? 'Yes' : 'No' }}</dd></div>
                <div><dt class="text-gray-500">Two-step sign-in</dt><dd class="font-medium">{{ \App\Support\TwoFactor::isOn($user) ? 'On since '.$user->two_factor_confirmed_at->format('j M Y').' · '.\App\Support\TwoFactor::codesLeft($user).' recovery codes left' : (\App\Support\TwoFactor::isExpectedOf($user) ? 'Not set up (required for this post on the live system)' : 'Off') }}</dd></div>
                <div><dt class="text-gray-500">Last sign-in</dt><dd class="font-medium">{{ $user->last_login_at?->format('j M Y, H:i') ?? 'Never' }}{{ $user->last_login_ip ? ' from '.$user->last_login_ip : '' }}</dd></div>
                <div><dt class="text-gray-500">Password</dt><dd class="font-medium">{{ $user->must_change_password ? 'Temporary (must be changed at next sign-in)' : 'Set by user'.($user->password_changed_at ? ' on '.$user->password_changed_at->format('j M Y') : '') }}</dd></div>
            </dl>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">HR record</h2></div>
            <div class="card-body text-sm">
                @if($user->staffRecord)
                    <p>Linked to <a href="{{ route('hr.staff.show', $user->staffRecord) }}" class="font-medium text-brand-700 hover:underline">{{ $user->staffRecord->formalName() }} ({{ $user->staffRecord->file_number }})</a>
                        · HR status: <strong>{{ $user->staffRecord->status->label() }}</strong>.</p>
                    <p class="mt-1 text-xs text-gray-500">Name, staff ID, rank, designation, posting and phone come from HR. ICT sets the login email, roles and permissions.</p>
                @else
                    <p class="text-gold-800">Not linked to an HR record.</p>
                    @if($unlinkedRecords->isNotEmpty())
                        <form method="POST" action="{{ route('admin.users.link-staff', $user) }}" class="mt-3 flex flex-wrap items-end gap-2"
                              onsubmit="return confirm('Link this account to the chosen HR record? The account will take its name, staff ID, rank and posting from HR.')">
                            @csrf
                            <div>
                                <label for="staff_record_id" class="form-label">HR record (without a login)</label>
                                <select id="staff_record_id" name="staff_record_id" class="form-input" required>
                                    <option value="">Choose…</option>
                                    @foreach($unlinkedRecords as $r)<option value="{{ $r->id }}">{{ $r->file_number }} — {{ mb_strtoupper($r->surname) }}, {{ $r->first_name }}</option>@endforeach
                                </select>
                            </div>
                            <button class="btn-secondary">Link</button>
                        </form>
                    @else
                        <p class="mt-1 text-xs text-gray-500">Ask HR to register this person first.</p>
                    @endif
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Delegations</h2></div>
            <div class="card-body space-y-2 text-sm">
                @forelse($user->delegationsReceived as $d)
                    <p>Acts for <strong>{{ $d->principal->name }}</strong> from {{ $d->starts_on->format('j M Y') }} {{ $d->ends_on ? 'to '.$d->ends_on->format('j M Y') : '(no end date)' }} · {{ $d->statusLabel() }}</p>
                @empty
                @endforelse
                @forelse($user->delegationsGiven as $d)
                    <p><strong>{{ $d->delegate->name }}</strong> acts for this user from {{ $d->starts_on->format('j M Y') }} {{ $d->ends_on ? 'to '.$d->ends_on->format('j M Y') : '(no end date)' }} · {{ $d->statusLabel() }}</p>
                @empty
                @endforelse
                @if($user->delegationsReceived->isEmpty() && $user->delegationsGiven->isEmpty())
                    <p class="text-gray-500">None.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Account actions</h2></div>
            <div class="card-body flex flex-wrap gap-3">
                <form method="POST" action="{{ route('admin.users.reset-password', $user) }}" onsubmit="return confirm('Issue a new temporary password for {{ addslashes($user->name) }}? Their current password stops working.')">
                    @csrf
                    <button class="btn-secondary">Issue temporary password</button>
                </form>
                @if (\App\Support\TwoFactor::isOn($user) && ! $user->is(auth()->user()))
                    <form method="POST" action="{{ route('admin.users.reset-two-factor', $user) }}" onsubmit="return confirm('Reset two-step sign-in for {{ addslashes($user->name) }}? Do this only when they have lost their phone and their recovery codes, and you have confirmed who they are.')">
                        @csrf
                        <button class="btn-secondary">Reset two-step sign-in</button>
                    </form>
                @endif
                @unless($user->is(auth()->user()))
                    <form method="POST" action="{{ route('admin.users.toggle-active', $user) }}" onsubmit="return confirm('{{ $user->is_active ? 'Deactivate' : 'Reactivate' }} {{ addslashes($user->name) }}?')">
                        @csrf @method('PATCH')
                        <button class="{{ $user->is_active ? 'btn-danger' : 'btn-primary' }}">{{ $user->is_active ? 'Deactivate account' : 'Reactivate account' }}</button>
                    </form>
                @endunless
            </div>
        </div>

        <a href="{{ route('admin.users.index') }}" class="text-sm text-brand-700 hover:underline">← All users</a>
    </div>
</x-app-layout>
