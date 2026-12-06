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
                <div><dt class="text-gray-500">Email</dt><dd class="font-medium">{{ $user->email }}</dd></div>
                <div><dt class="text-gray-500">Phone</dt><dd class="font-medium">{{ $user->phone ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Rank</dt><dd class="font-medium">{{ $user->rank->label() }}</dd></div>
                <div><dt class="text-gray-500">Designation</dt><dd class="font-medium">{{ $user->designation ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Directorate / Department</dt><dd class="font-medium">{{ $user->directorate?->name ?? '—' }}{{ $user->department ? ' / '.$user->department->name : '' }}</dd></div>
                <div><dt class="text-gray-500">Roles</dt><dd class="font-medium">{{ $user->roles->map(fn ($r) => \App\Support\Roles::label($r->name))->join(', ') ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Confidential audit permission</dt><dd class="font-medium">{{ $user->hasDirectPermission(\App\Support\Roles::AUDIT_CONFIDENTIAL) ? 'Yes' : 'No' }}</dd></div>
                <div><dt class="text-gray-500">Last sign-in</dt><dd class="font-medium">{{ $user->last_login_at?->format('j M Y, H:i') ?? 'Never' }}{{ $user->last_login_ip ? ' from '.$user->last_login_ip : '' }}</dd></div>
                <div><dt class="text-gray-500">Password</dt><dd class="font-medium">{{ $user->must_change_password ? 'Temporary (must be changed at next sign-in)' : 'Set by user'.($user->password_changed_at ? ' on '.$user->password_changed_at->format('j M Y') : '') }}</dd></div>
            </dl>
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
