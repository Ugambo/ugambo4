<x-app-layout title="Import users">
    <x-slot name="header">Import users from CSV</x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @if(session('imported'))
            @php $imported = session('imported'); @endphp
            <div class="card border-2 border-gold-400">
                <div class="card-header bg-gold-50">
                    <h2 class="font-semibold text-gold-900">{{ count($imported) }} {{ Str::plural('user', count($imported)) }} imported. Temporary passwords are shown only once.</h2>
                    <button type="button" onclick="window.print()" class="btn-secondary btn-sm">Print</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>Staff ID</th><th>Name</th><th>Email</th><th>Temporary password</th></tr></thead>
                        <tbody>
                        @foreach($imported as $row)
                            <tr><td>{{ $row['staff_id'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['email'] }}</td><td class="font-mono">{{ $row['password'] }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-4 py-2 text-xs text-gray-600">Hand each password to its owner privately. Everyone must choose a new password at first sign-in.</p>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Upload</h2><a href="{{ route('admin.users.import.template') }}" class="text-sm text-brand-700 hover:underline">Download template</a></div>
            <form method="POST" action="{{ route('admin.users.import.store') }}" enctype="multipart/form-data" class="card-body space-y-4">
                @csrf
                <div>
                    <label for="file" class="form-label">CSV file (saved from Excel as "CSV UTF-8")</label>
                    <input id="file" name="file" type="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-gray-600">Every row is checked first. If any row has a problem, nothing is imported and you get a list of what to fix.</p>
                <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Check and import</button>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Columns</h2></div>
            <div class="card-body text-sm">
                <p class="mb-2">First row must be the column names: <code class="rounded bg-gray-100 px-1">{{ implode(',', $columns) }}</code></p>
                <ul class="list-inside list-disc space-y-1 text-gray-700">
                    <li><strong>staff_id, name, email, rank</strong> are required. Staff ID and email must be new.</li>
                    <li><strong>rank</strong>: {{ collect($ranks)->map(fn ($r) => $r->value.' ('.$r->label().')')->join(', ') }}.</li>
                    <li><strong>directorate</strong>: abbreviation or full name, e.g.
                        {{ $directorates->pluck('abbreviation')->join(', ') }}. Leave blank for the Office of the EC.</li>
                    <li><strong>department</strong>: name or abbreviation within that directorate.</li>
                    <li><strong>roles</strong> (optional, separate several with ;): {{ collect($roles)->except('super_admin')->keys()->join(', ') }}. Super Admin is never granted by import.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
