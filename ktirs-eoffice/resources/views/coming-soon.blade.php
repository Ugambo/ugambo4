<x-app-layout :title="$title">
    <x-slot name="header">{{ $title }}</x-slot>

    <div class="card mx-auto max-w-xl p-8 text-center">
        <x-icon name="clock" class="mx-auto h-10 w-10 text-brand-600" />
        <h2 class="mt-3 text-lg font-semibold">{{ $title }} is coming in Phase {{ $phase }}</h2>
        <p class="mt-2 text-sm text-gray-600">This part of the e-Office is planned and will appear here once Phase {{ $phase }} is built and approved.</p>
        <a href="{{ route('dashboard') }}" class="btn-secondary mt-6">Back to dashboard</a>
    </div>
</x-app-layout>
