<x-app-layout :title="$handles ? 'Information received' : 'Information I gave'">
    <x-slot name="header">{{ $handles ? 'Information received' : 'Information I gave' }}</x-slot>
    @include('intelligence.nav')

    <form method="GET" class="mb-4 flex items-center gap-2">
        <label for="status" class="sr-only">Show</label>
        <select id="status" name="status" class="form-input w-auto" data-autosubmit>
            @foreach(['received' => 'Waiting', 'case_opened' => 'A case was opened', 'filed' => 'Filed', 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
        </select>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Information</th>@if($handles)<th>From</th>@endif<th>Received</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($tips as $t)
                    <tr>
                        <td><a href="{{ route('intelligence.tips.show', $t) }}" class="font-medium text-brand-800 hover:underline">{{ $t->subject }}</a><div class="font-mono text-xs text-gray-500">{{ $t->number }}</div></td>
                        @if($handles)<td class="text-sm">{{ $t->reporter->name }}@if($t->hide_name)<div class="text-xs text-gray-500">Name kept from investigators</div>@endif</td>@endif
                        <td class="text-sm">{{ $t->created_at->format('j M Y') }}</td>
                        <td><span @class(['badge', 'bg-gold-100 text-gold-900' => $t->status === 'received', 'bg-green-100 text-green-800' => $t->status === 'case_opened', 'bg-gray-100 text-gray-700' => $t->status === 'filed'])>{{ $handles || $t->status === 'received' ? $t->statusLabel() : 'Dealt with' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-8 text-center text-sm text-gray-500">{{ $handles ? 'Nothing here.' : 'You have not given any information.' }} <a href="{{ route('intelligence.tips.create') }}" class="text-brand-700 hover:underline">Give information</a></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $tips->links() }}</div>
</x-app-layout>
