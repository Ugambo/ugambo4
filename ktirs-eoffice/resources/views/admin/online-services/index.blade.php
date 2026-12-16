<x-app-layout title="Landing page: online services">
    <x-slot name="header">Landing page: online services</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">The Service's online portals listed on the public <a href="{{ route('home') }}" target="_blank" class="text-brand-700 hover:underline">landing page</a>.
            The tax assistance there points visitors to them by what each is for.</p>
        <a href="{{ route('admin.online-services.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New online service</a>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Order</th><th>Service</th><th class="hidden md:table-cell">Address</th><th class="hidden lg:table-cell">Tax assistance uses it for</th><th>Shown</th><th></th></tr></thead>
            <tbody>
            @forelse($services as $s)
                <tr>
                    <td class="text-gray-500">{{ $s->sort_order }}</td>
                    <td><span class="flex items-center gap-2 font-medium"><x-icon :name="$s->icon" class="h-4 w-4 text-brand-600" /> {{ $s->name }}</span>
                        <span class="text-xs text-gray-500">{{ collect(['Shortcut' => $s->show_in_shortcuts, 'Footer' => $s->show_in_footer])->filter()->keys()->join(' · ') }}</span></td>
                    <td class="hidden md:table-cell"><a href="{{ $s->url }}" target="_blank" rel="noopener noreferrer" class="break-all text-brand-700 hover:underline">{{ $s->url }}</a></td>
                    <td class="hidden lg:table-cell text-gray-600">{{ $s->key ? \App\Models\OnlineService::KEYS[$s->key] ?? $s->key : '—' }}</td>
                    <td><x-status-badge :active="$s->is_active" on="Shown" off="Hidden" /></td>
                    <td class="text-right"><a href="{{ route('admin.online-services.edit', $s) }}" class="text-brand-700 hover:underline">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No online services yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
