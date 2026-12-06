<x-app-layout title="Reports">
    <x-slot name="header">Reports</x-slot>

    <p class="mb-4 text-sm text-gray-600">Covering: <strong>{{ $scope->label() }}</strong>. Each report can be filtered by period, directorate and kind of document, and exported to Excel (CSV) or PDF.</p>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        @foreach($reports as $key => [$title, $intro])
            <a href="{{ route('reports.show', $key) }}" class="card card-body block transition hover:border-brand-300 hover:shadow">
                <h2 class="font-semibold text-brand-800">{{ $title }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ $intro }}</p>
            </a>
        @endforeach
    </div>

    @if(auth()->user()->canViewAuditLog())
        <p class="mt-6 text-sm text-gray-600">Who did what, and when: see the <a href="{{ route('admin.audit-log.index') }}" class="text-brand-700 underline">audit log</a>.</p>
    @endif
</x-app-layout>
