<x-app-layout title="Import employers' returns">
    <x-slot name="header">Import employers' annual returns</x-slot>
    @include('tax-audit.partials.nav')

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('tax-audit.employers.template', ['year' => $year]) }}" class="text-sm text-brand-700 hover:underline">Download the {{ $year }} list as a template</a></div>
            <form method="POST" action="{{ route('tax-audit.employers.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">@csrf
                <div><label for="year" class="form-label">Returns for the year</label><input id="year" name="year" type="number" required value="{{ old('year', $year) }}" class="form-input w-32">@error('year')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div>
                    <label for="file" class="form-label">CSV file (in Excel: File → Save As → "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600">Every row is checked first. If any row has a problem, nothing is imported and you get a list of what to fix. An employer already on the year's list is updated; a new one is added. Blank cells leave what is recorded as it is.</p>
                <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">The first row must be the column names: <code class="break-all rounded bg-gray-100 px-1">employer_name,tin,address,office_code,received_on,staff_count,total_emoluments,paye_deducted</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>employer_name</strong> is required; everything else may be blank.</li>
                    <li><strong>office_code</strong>: the tax office's code, e.g. {{ $offices->take(3)->pluck('code')->join(', ') }}.</li>
                    <li><strong>received_on</strong>: the date the return came in (YYYY-MM-DD or DD/MM/YYYY). Leave it blank if not yet received.</li>
                    <li><strong>staff_count</strong>, <strong>total_emoluments</strong>, <strong>paye_deducted</strong>: from the return.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
