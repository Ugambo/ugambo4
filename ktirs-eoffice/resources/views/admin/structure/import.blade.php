<x-app-layout title="Import the structure">
    <x-slot name="header">Import the organisation structure</x-slot>

    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card card-body space-y-3 text-sm text-gray-700">
            <p>Load or update Directorates, Departments, units, Area Revenue Offices and their desks from an Excel file saved as CSV.
                Rows are matched by <strong>code</strong>: a known code is updated, a new code is added. Nothing is deleted.
                If any row has a problem, nothing is imported and every problem is listed.</p>
            <p>The easiest way: <a href="{{ route('admin.structure.export') }}" class="text-brand-700 hover:underline">download the current structure</a>,
                change it in Excel, save as CSV and upload it here.</p>
            <ul class="list-inside list-disc space-y-1">
                <li><strong>level</strong>: @foreach($levels as $v => $l)<span class="font-mono">{{ $v }}</span> ({{ $l }})@if(! $loop->last), @endif @endforeach</li>
                <li><strong>code</strong>: unique, e.g. ROD, PITD, ARO-FUN, FUN-COL. Department codes appear in reference numbers.</li>
                <li><strong>name</strong>: e.g. Revenue Operations Directorate, Personal Income Tax, Funtua Area Revenue Office.</li>
                <li><strong>parent_code</strong>: a department's Directorate (blank for a unit of the Executive Chairman's office); a unit's or Area Revenue Office's
                    Department; a desk's Area Revenue Office.</li>
                <li><strong>location</strong> (optional): the address of an Area Revenue Office.</li>
                <li><strong>sort_order</strong> and <strong>active</strong> (optional): display order; yes or no.</li>
            </ul>
            <p class="text-gray-500">Heads are not set here: an Executive Director, Director or Area Revenue Controller is set when HR posts them, or in Admin.</p>
        </div>

        <form method="POST" action="{{ route('admin.structure.import.store') }}" enctype="multipart/form-data" class="card card-body flex flex-wrap items-end gap-3">
            @csrf
            <div class="flex-1">
                <label for="file" class="form-label">CSV file</label>
                <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
            </div>
            <button class="btn-primary">Import</button>
        </form>
    </div>
</x-app-layout>
