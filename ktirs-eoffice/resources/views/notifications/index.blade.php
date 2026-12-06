<x-app-layout title="Notifications">
    <x-slot name="header">Notifications</x-slot>

    <div class="card">
        <div class="card-header">
            <p class="text-sm text-gray-600">Updates on documents you wrote, hold, or were copied on.</p>
            @if(auth()->user()->unreadNotifications()->exists())
                <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="btn-secondary btn-sm">Mark all read</button></form>
            @endif
        </div>
        <ul class="divide-y divide-gray-100">
            @forelse($notifications as $n)
                <li>
                    <a href="{{ route('notifications.open', $n->id) }}" @class(['flex items-start gap-3 px-4 py-3 hover:bg-gray-50 sm:px-6', 'bg-brand-50/50' => ! $n->read_at])>
                        <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-brand-600' => ! $n->read_at, 'bg-transparent' => $n->read_at])></span>
                        <span class="min-w-0 flex-1">
                            <span @class(['block text-sm', 'font-semibold text-gray-900' => ! $n->read_at, 'text-gray-700' => $n->read_at])>{{ $n->data['headline'] ?? 'Update' }}</span>
                            <span class="block truncate text-xs text-gray-500">{{ $n->data['reference'] ?? '' }}@if(! empty($n->data['subject'])) · {{ $n->data['subject'] }}@endif</span>
                        </span>
                        @if(in_array($n->data['urgency'] ?? null, ['urgent', 'very_urgent'], true))
                            <span class="badge {{ \App\Enums\Urgency::from($n->data['urgency'])->badgeClasses() }}">{{ \App\Enums\Urgency::from($n->data['urgency'])->label() }}</span>
                        @endif
                        <time class="shrink-0 text-xs text-gray-400" datetime="{{ $n->created_at->toIso8601String() }}" title="{{ $n->created_at->format('j M Y, H:i') }}">{{ $n->created_at->diffForHumans() }}</time>
                    </a>
                </li>
            @empty
                <li class="px-6 py-12 text-center text-sm text-gray-500">No notifications yet.</li>
            @endforelse
        </ul>
        @if($notifications->hasPages())<div class="card-body border-t border-gray-100">{{ $notifications->links() }}</div>@endif
    </div>
</x-app-layout>
