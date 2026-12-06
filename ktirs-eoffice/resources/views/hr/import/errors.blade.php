<x-app-layout title="Import problems">
    <x-slot name="header">Import not done: please fix the file</x-slot>

    <div class="mx-auto max-w-4xl space-y-4">
        <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ count($errors_by_line) }} of {{ $total }} {{ Str::plural('row', $total) }} have problems. Nothing was imported. Correct these lines and upload the file again.
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th class="w-20">Line</th><th>Problems</th></tr></thead>
                <tbody>
                @foreach($errors_by_line as $line => $problems)
                    <tr><td class="font-mono">{{ $line }}</td><td><ul class="list-inside list-disc">@foreach($problems as $p)<li>{{ $p }}</li>@endforeach</ul></td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <a href="{{ $back ?? route('hr.staff.import') }}" class="btn-primary">Upload corrected file</a>
    </div>
</x-app-layout>
