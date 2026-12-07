<x-app-layout title="Import a bank statement">
    <x-slot name="header">Import a bank statement</x-slot>
    @include('revenue.partials.nav')

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('revenue.bank.template') }}" class="text-sm text-brand-700 hover:underline">Download a template</a></div>
            <form method="POST" action="{{ route('revenue.bank.import.store') }}" enctype="multipart/form-data" class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">@csrf
                <div><label for="bank" class="form-label">Bank</label><input id="bank" name="bank" required maxlength="60" value="{{ old('bank') }}" list="banks" class="form-input">@error('bank')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="account" class="form-label">Revenue account number</label><input id="account" name="account" required maxlength="30" value="{{ old('account') }}" class="form-input font-mono">@error('account')<p class="form-error">{{ $message }}</p>@enderror</div>
                <datalist id="banks">@foreach($banks->unique('bank') as $b)<option value="{{ $b->bank }}">@endforeach</datalist>
                <div class="sm:col-span-2">
                    <label for="file" class="form-label">CSV file (in Excel: File → Save As → "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600 sm:col-span-2">One account's statement per file. Only credits are kept (debits and zero lines are left out). Lines already imported are skipped. After the import, credits are matched to receipts automatically where they can be.</p>
                <div class="sm:col-span-2"><button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button></div>
            </form>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">The first row must be the column names: <code class="break-all rounded bg-gray-100 px-1">{{ implode(',', $columns) }}</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>value_date</strong> (YYYY-MM-DD or DD/MM/YYYY) and <strong>amount</strong> (credits above zero) are required.</li>
                    <li><strong>reference</strong>: the transaction reference, matched against the receipts' payment_reference. <strong>narration</strong> as on the statement.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
