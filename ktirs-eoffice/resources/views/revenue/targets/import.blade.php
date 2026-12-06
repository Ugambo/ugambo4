<x-app-layout title="Import revenue targets">
    <x-slot name="header">Import revenue targets</x-slot>
    @include('revenue.partials.nav')
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card card-body space-y-3 text-sm text-gray-700">
            <p>Load targets for every office from an Excel file saved as CSV. <a href="{{ route('revenue.targets.template', ['year' => now()->year]) }}" class="text-brand-700 hover:underline">Download the template for {{ now()->year }}</a>:
                it lists every office and tax head with the current annual target.</p>
            <ul class="list-inside list-disc space-y-1">
                <li><strong>office_code</strong>: {{ $centres->pluck('code')->take(6)->join(', ') }} …</li>
                <li><strong>tax_head_code</strong>: {{ $heads->pluck('code')->join(', ') }}</li>
                <li><strong>year</strong>, and <strong>month</strong>: 1 to 12 for a monthly target, or <span class="font-mono">all</span> (or blank) for an annual amount, spread evenly over the twelve months.</li>
                <li><strong>amount</strong> in naira. A blank amount leaves that target as it is; 0 removes it.</li>
            </ul>
            <p class="text-gray-500">If any row has a problem, nothing is imported and every problem is listed.</p>
        </div>
        <form method="POST" action="{{ route('revenue.targets.import.store') }}" enctype="multipart/form-data" class="card card-body flex flex-wrap items-end gap-3">
            @csrf
            <div class="flex-1"><label for="file" class="form-label">CSV file</label><input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm"></div>
            <button class="btn-primary">Import</button>
        </form>
    </div>
</x-app-layout>
