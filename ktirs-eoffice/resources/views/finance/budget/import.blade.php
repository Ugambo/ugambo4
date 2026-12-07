<x-app-layout title="Import the budget">
    <x-slot name="header">Import the budget from Excel</x-slot>
    @include('finance.partials.nav')

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('finance.budget.template') }}" class="text-sm text-brand-700 hover:underline">Download the current budget as a template</a></div>
            <form method="POST" action="{{ route('finance.budget.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">
                @csrf
                <div>
                    <label for="file" class="form-label">CSV file (in Excel: File → Save As → "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600">Every row is checked first. If any row has a problem, nothing is imported and you get a list of what to fix. A line already in the budget (same code and department) is updated; a new one is added.</p>
                <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">The first row must be the column names: <code class="break-all rounded bg-gray-100 px-1">code,name,category,department_code,year,amount</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>code</strong>: the economic code, e.g. 22020101.</li>
                    <li><strong>category</strong>: {{ collect($categories)->map(fn ($l, $v) => $v.' ('.$l.')')->join(', ') }}.</li>
                    <li><strong>department_code</strong>: the department's code, e.g. FAD. Leave it blank for an agency-wide line.</li>
                    <li><strong>year</strong> and <strong>amount</strong>: the appropriation for that year. A blank amount leaves the year's budget as it is. The budget cannot be set below what the line has already paid and committed.</li>
                    <li>Supplementary budgets and virements are recorded on each line, not imported.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
