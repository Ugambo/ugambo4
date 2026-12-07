<x-app-layout title="Import receipts">
    <x-slot name="header">Import receipts</x-slot>
    @include('revenue.partials.nav')

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('revenue.collections.template') }}" class="text-sm text-brand-700 hover:underline">Download a template</a></div>
            <form method="POST" action="{{ route('revenue.collections.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">@csrf
                <div>
                    <label for="file" class="form-label">CSV file (in Excel: File → Save As → "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600">The receipts report from the payment platform. Every row is checked first; if any row has a problem, nothing is imported and you get a list of what to fix. Receipts already imported are skipped, so overlapping exports are safe.</p>
                <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button>
            </form>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">The first row must be the column names: <code class="break-all rounded bg-gray-100 px-1">{{ implode(',', $columns) }}</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>receipt_number</strong>, <strong>paid_on</strong> (YYYY-MM-DD or DD/MM/YYYY), <strong>payer_name</strong>, <strong>bank</strong> and <strong>amount</strong> are required.</li>
                    <li><strong>tax_head</strong>: the code, one of {{ $heads->pluck('code')->join(', ') }}.</li>
                    <li><strong>office_code</strong>: the revenue office, e.g. {{ $offices->take(4)->pluck('code')->join(', ') }}.</li>
                    <li><strong>tin</strong> links the receipt to a taxpayer on the register; <strong>assessment_number</strong> links it to an issued assessment; <strong>mda</strong> names the MDA for non-tax revenue. All three may be blank.</li>
                    <li><strong>payment_reference</strong>: the bank's transaction reference. With it, receipts match bank credits automatically.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
