<x-app-layout title="Delegations">
    <x-slot name="header">Delegations</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">A delegate (for example a Secretary/PA) may act for a principal between the given dates. Every action is recorded as "by the delegate on behalf of the principal".</p>
        <a href="{{ route('admin.delegations.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New delegation</a>
    </div>

    <div class="mb-3 flex gap-2 text-sm">
        <a href="{{ route('admin.delegations.index', ['show' => 'current']) }}" @class(['rounded-full px-3 py-1', 'bg-brand-700 text-white' => $show === 'current', 'bg-white border border-gray-300' => $show !== 'current'])>Current and scheduled</a>
        <a href="{{ route('admin.delegations.index', ['show' => 'all']) }}" @class(['rounded-full px-3 py-1', 'bg-brand-700 text-white' => $show === 'all', 'bg-white border border-gray-300' => $show !== 'all'])>All, including ended</a>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Principal</th><th>Delegate</th><th>Period</th><th class="hidden md:table-cell">Reason</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($delegations as $d)
                <tr>
                    <td class="font-medium">{{ $d->principal->name }}<div class="text-xs text-gray-500">{{ $d->principal->designation }}</div></td>
                    <td>{{ $d->delegate->name }}<div class="text-xs text-gray-500">{{ $d->delegate->designation }}</div></td>
                    <td class="whitespace-nowrap">{{ $d->starts_on->format('j M Y') }} – {{ $d->ends_on?->format('j M Y') ?? 'no end date' }}</td>
                    <td class="hidden md:table-cell">{{ $d->reason }}</td>
                    <td>
                        @php $status = $d->statusLabel(); @endphp
                        <span @class(['badge', 'bg-brand-100 text-brand-800' => $status === 'Active', 'bg-gold-100 text-gold-800' => $status === 'Scheduled', 'bg-gray-200 text-gray-700' => in_array($status, ['Expired', 'Revoked'])])>{{ $status }}</span>
                    </td>
                    <td class="text-right">
                        @if($d->is_active && $status !== 'Expired')
                            <form method="POST" action="{{ route('admin.delegations.revoke', $d) }}" onsubmit="return confirm('Revoke this delegation now?')">
                                @csrf @method('PATCH')
                                <button class="text-sm text-red-700 hover:underline">Revoke</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No delegations.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $delegations->links() }}</div>
</x-app-layout>
