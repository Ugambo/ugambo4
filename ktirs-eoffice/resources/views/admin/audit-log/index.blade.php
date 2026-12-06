<x-app-layout title="Audit log">
    <x-slot name="header">Audit log</x-slot>

    <p class="mb-3 text-sm text-gray-600">{{ number_format($activities->total()) }} {{ Str::plural('entry', $activities->total()) }} match. Exports are recorded in the log.</p>

    <form method="GET" class="card mb-4 grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
        <div class="lg:col-span-2">
            <label for="q" class="form-label">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Description or details">
        </div>
        <div>
            <label for="log" class="form-label">Category</label>
            <select id="log" name="log" class="form-input">
                <option value="">All</option>
                @foreach($logs as $log)<option value="{{ $log }}" @selected(($filters['log'] ?? '') === $log)>{{ ucfirst($log) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="event" class="form-label">Event</label>
            <select id="event" name="event" class="form-input">
                <option value="">Any</option>
                @foreach($events as $e)<option value="{{ $e }}" @selected(($filters['event'] ?? '') === $e)>{{ str_replace('_', ' ', $e) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="user" class="form-label">Done by</label>
            <select id="user" name="user" class="form-input">
                <option value="">Anyone</option>
                @foreach($users as $u)<option value="{{ $u->id }}" @selected(($filters['user'] ?? '') == $u->id)>{{ $u->name }} ({{ $u->staff_id }})</option>@endforeach
            </select>
        </div>
        <div><label for="ip" class="form-label">IP address</label><input id="ip" name="ip" value="{{ $filters['ip'] ?? '' }}" class="form-input" placeholder="e.g. 102.89."></div>
        <div><label for="from" class="form-label">From</label><input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
        <div><label for="to" class="form-label">To</label><input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
        <div class="flex flex-wrap gap-2 lg:col-span-6">
            <button class="btn-primary">Filter</button>
            <a href="{{ route('admin.audit-log.index') }}" class="btn-secondary">Clear</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary sm:ml-auto">Export Excel (CSV)</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn-secondary">Export PDF</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>When</th><th>Who</th><th>What</th><th class="hidden lg:table-cell">Details</th></tr></thead>
            <tbody>
            @forelse($activities as $a)
                @php
                    $props = $a->properties?->toArray() ?? [];
                    $ip = $props['ip'] ?? null;
                    unset($props['ip'], $props['user_agent']);
                    $subjectLabel = \App\Http\Controllers\Admin\AuditLogController::subjectLabel($a);
                @endphp
                <tr>
                    <td class="whitespace-nowrap text-xs">{{ $a->created_at->format('j M Y') }}<br>{{ $a->created_at->format('H:i:s') }}</td>
                    <td class="text-sm">{{ $a->causer?->name ?? 'System / not signed in' }}@if($ip)<div class="text-xs text-gray-400">{{ $ip }}</div>@endif</td>
                    <td>
                        <span class="badge bg-gray-100 text-gray-700">{{ $a->log_name }}</span>
                        <span class="font-medium">{{ ucfirst($a->description) }}</span>
                        @if($subjectLabel)<div class="text-xs text-gray-500">{{ $subjectLabel }}</div>@endif
                    </td>
                    <td class="hidden max-w-md lg:table-cell">
                        @if($props)
                            <details class="text-xs"><summary class="cursor-pointer text-brand-700">Show</summary>
                                <pre class="mt-1 whitespace-pre-wrap break-all rounded bg-gray-50 p-2">{{ json_encode($props, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                            </details>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-gray-500">No entries.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $activities->links() }}</div>
</x-app-layout>
