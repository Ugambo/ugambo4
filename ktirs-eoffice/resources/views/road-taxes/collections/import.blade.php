<x-app-layout title="Import lodgements">
    <x-slot name="header">Import lodgements</x-slot>
    @include('road-taxes.partials.nav')

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('road-taxes.collections.template') }}" class="text-sm text-brand-700 hover:underline">Download a template</a></div>
            <form method="POST" action="{{ route('road-taxes.collections.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">@csrf
                <div>
                    <label for="file" class="form-label">CSV file (in Excel: File → Save As → "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600">From the bank statement or the platform's settlement report. Every row is checked first; if any row has a problem, nothing is imported and you get a list of what to fix. A bank reference already recorded is refused.</p>
                <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button>
            </form>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">The first row must be the column names: <code class="break-all rounded bg-gray-100 px-1">{{ implode(',', $columns) }}</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>office_code</strong>: the revenue office, e.g. {{ $offices->take(3)->pluck('code')->join(', ') }}. You can import only for offices you work at.</li>
                    <li><strong>collection_date</strong>: the day whose takings were banked; <strong>banked_on</strong>: the date of the lodgement (YYYY-MM-DD or DD/MM/YYYY).</li>
                    <li><strong>bank</strong>, <strong>reference</strong> (teller or transaction reference) and <strong>amount</strong> are required. <strong>agent_code</strong> may be blank.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
