<x-app-layout title="Dashboard">
    <x-slot name="header">Dashboard</x-slot>

    @php
        $tones = [
            'brand' => 'border-brand-600 text-brand-700',
            'slate' => 'border-slate-500 text-slate-700',
            'red' => 'border-red-500 text-red-700',
            'gold' => 'border-gold-500 text-gold-700',
        ];
    @endphp

    <div class="mb-6">
        <h2 class="text-xl font-semibold text-gray-900">Welcome, {{ $user->name }}</h2>
        <p class="text-sm text-gray-500">
            {{ $user->designation ?: $user->rank->label() }}@if($user->directorate) · {{ $user->directorate->name }}@endif
            · {{ now()->format('l, j F Y') }}
        </p>
    </div>

    @if($actingFor->isNotEmpty())
        <div class="mb-6 rounded-md border border-gold-300 bg-gold-50 px-4 py-3 text-sm text-gold-800">
            You can currently act on behalf of
            <strong>{{ $actingFor->map(fn ($p) => $p->name.' ('.($p->designation ?: $p->rank->label()).')')->join(', ', ' and ') }}</strong>.
            Anything you do for them is recorded as "by {{ $user->name }} on behalf of …".
        </div>
    @endif

    <section aria-label="My work" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach($myWork as $item)
            <a href="{{ route($item['route']) }}" class="card border-l-4 {{ $tones[$item['tone']] }} p-4 transition hover:shadow-md">
                <div class="text-3xl font-bold">{{ $item['value'] }}</div>
                <div class="mt-1 text-xs font-medium text-gray-600 sm:text-sm">{{ $item['label'] }}</div>
            </a>
        @endforeach
    </section>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2">
            <div class="card-header"><h3 class="font-semibold">Awaiting my action</h3><a href="{{ route('inbox.index') }}" class="text-sm text-brand-700 hover:underline">Open inbox</a></div>
            <div class="card-body text-sm text-gray-500">
                Nothing yet. Memos, letters and requests that reach you will be listed here, most urgent first (from Phase 2).
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3 class="font-semibold">Recent circulars</h3></div>
            <div class="card-body text-sm text-gray-500">No circulars yet (Phase 6).</div>
        </section>
    </div>

    @if($orgWide)
        <section class="card mt-6">
            <div class="card-header">
                <h3 class="font-semibold">Organisation-wide: pending by directorate</h3>
                <span class="text-xs text-gray-500">Figures go live with e-Memo (Phase 2)</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Directorate</th><th>Director</th><th class="text-right">Pending</th><th class="text-right">Overdue</th></tr></thead>
                    <tbody>
                    @foreach($orgWide as $row)
                        <tr>
                            <td class="font-medium">{{ $row['directorate']->name }} <span class="text-gray-400">({{ $row['directorate']->abbreviation }})</span></td>
                            <td>{{ $row['directorate']->head?->name ?? '—' }}</td>
                            <td class="text-right">{{ $row['pending'] }}</td>
                            <td class="text-right">{{ $row['overdue'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($admin)
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Administration</h3><a href="{{ route('admin.users.index') }}" class="text-sm text-brand-700 hover:underline">Manage users</a></div>
            <dl class="card-body grid grid-cols-2 gap-4 text-sm sm:grid-cols-5">
                <div><dt class="text-gray-500">Active users</dt><dd class="text-2xl font-bold">{{ $admin['active_users'] }}</dd></div>
                <div><dt class="text-gray-500">Deactivated</dt><dd class="text-2xl font-bold">{{ $admin['inactive_users'] }}</dd></div>
                <div><dt class="text-gray-500">Not yet signed in</dt><dd class="text-2xl font-bold">{{ $admin['awaiting_first_sign_in'] }}</dd></div>
                <div><dt class="text-gray-500">Directorates</dt><dd class="text-2xl font-bold">{{ $admin['directorates'] }}</dd></div>
                <div><dt class="text-gray-500">Delegations in force</dt><dd class="text-2xl font-bold">{{ $admin['current_delegations'] }}</dd></div>
            </dl>
        </section>
    @endif
</x-app-layout>
