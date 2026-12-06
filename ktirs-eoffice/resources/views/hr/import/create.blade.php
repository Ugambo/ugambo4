<x-app-layout title="Import staff records">
    <x-slot name="header">Import staff records from a spreadsheet</x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('hr.staff.import.template') }}" class="text-sm text-brand-700 hover:underline">Download template</a></div>
            <form method="POST" action="{{ route('hr.staff.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">
                @csrf
                <div>
                    <label for="file" class="form-label">CSV file (in Excel: File → Save As → "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600">Every row is checked first. If any row has a problem, nothing is imported and you get a list of what to fix. Imported staff appear on the nominal roll as in service; ICT then creates their logins.</p>
                <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">The first row must be the column names: <code class="break-all rounded bg-gray-100 px-1">{{ implode(',', $columns) }}</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>{{ implode(', ', $required) }}</strong> are required. The file number must be new; it is also the staff ID used to sign in.</li>
                    <li><strong>gender</strong>: male or female (M/F also accepted).</li>
                    <li><strong>rank</strong>: {{ collect($ranks)->map(fn ($r) => $r->value.' ('.$r->label().')')->join(', ') }}.</li>
                    <li><strong>employment_type</strong> (blank = permanent): {{ implode(', ', array_keys($employmentTypes)) }}.</li>
                    <li><strong>directorate</strong>: the department's code or full name, e.g. {{ $directorates->pluck('abbreviation')->join(', ') }}. Blank for the Office of the EC.</li>
                    <li><strong>department</strong>: the unit or Area Revenue Office (name or code) within that department.</li>
                    <li><strong>Dates</strong>: YYYY-MM-DD or DD/MM/YYYY.</li>
                    <li>Personal details such as NIN, bank and pension are entered on each record afterwards, not in bulk.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
