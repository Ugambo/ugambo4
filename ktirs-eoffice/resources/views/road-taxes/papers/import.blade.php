<x-app-layout title="Import papers">
    <x-slot name="header">Import papers from the licensing platform</x-slot>
    @include('road-taxes.partials.nav')

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('road-taxes.papers.template') }}" class="text-sm text-brand-700 hover:underline">Download a template</a></div>
            <form method="POST" action="{{ route('road-taxes.papers.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">@csrf
                <div>
                    <label for="file" class="form-label">CSV file (in Excel: File → Save As → "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600">Every row is checked first. If any row has a problem, nothing is imported and you get a list of what to fix. A vehicle not yet on the register is added from its row. No money moves here: the fees were paid on the platform, and are recorded for the collections and reports.</p>
                <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">The first row must be the column names: <code class="break-all rounded bg-gray-100 px-1">{{ implode(',', $columns) }}</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>kind</strong>, <strong>holder_name</strong>, <strong>issued_on</strong> and <strong>office_code</strong> are required. kind is one of: <span class="break-all">{{ implode(', ', array_keys($kinds)) }}</span>.</li>
                    <li><strong>plate_number</strong> is required for a vehicle's paper (not for a driver's licence or learner's permit). If the vehicle is not on the register, give <strong>vehicle_type</strong> ({{ implode(', ', array_keys($types)) }}) and, if known, <strong>make</strong> and <strong>model</strong>.</li>
                    <li><strong>office_code</strong>: the revenue office, e.g. {{ $offices->take(3)->pluck('code')->join(', ') }}. You can import only for offices you work at.</li>
                    <li><strong>issued_on</strong>, <strong>expires_on</strong>: YYYY-MM-DD or DD/MM/YYYY. A blank expiry or <strong>amount</strong> is taken from the fee schedule.</li>
                    <li><strong>number</strong>: the platform's paper number (blank = the next KTIRS number). <strong>agent_code</strong>: the agent's code, or blank if none.@if($agents->isNotEmpty()) Codes: {{ $agents->join(', ') }}.@endif</li>
                    <li>A change of ownership names the new owner as <strong>holder_name</strong>: the register is brought up to date.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
