<x-app-layout title="Staff without accounts">
    <x-slot name="header">Staff without login accounts</x-slot>

    <div class="space-y-6">
        @if($created)
            <div class="card border-2 border-gold-400">
                <div class="card-header bg-gold-50">
                    <h2 class="font-semibold text-gold-900">{{ count($created) }} {{ Str::plural('account', count($created)) }} created. Temporary passwords are shown only once.</h2>
                    <button type="button" onclick="window.print()" class="btn-secondary btn-sm">Print</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>Staff ID</th><th>Name</th><th>Login email</th><th>Temporary password</th></tr></thead>
                        <tbody>
                        @foreach($created as $row)
                            <tr><td class="font-mono">{{ $row['staff_id'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['email'] ?: '— (signs in with staff ID)' }}</td><td class="select-all font-mono">{{ $row['password'] }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-4 py-2 text-xs text-gray-600">Hand each password to its owner privately. Everyone must choose a new password at first sign-in. Roles (HR, Registry, Secretary …) are set on each user's page.</p>
            </div>
        @endif

        <p class="text-sm text-gray-600">HR registers every staff member; ICT then creates the login. Name, staff ID, rank and posting come from the HR record and stay in step with it.</p>

        <form method="GET" class="card grid grid-cols-1 gap-3 p-4 sm:grid-cols-4">
            <div class="sm:col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Name or file number"></div>
            <div>
                <label for="directorate" class="form-label">Directorate</label>
                <select id="directorate" name="directorate" class="form-input"><option value="">All</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach</select>
            </div>
            <div class="flex items-end gap-2"><button class="btn-primary">Filter</button><a href="{{ route('admin.accounts.index') }}" class="btn-secondary">Clear</a></div>
        </form>

        <form method="POST" action="{{ route('admin.accounts.store') }}" class="card" x-data="{ all: false }"
              onsubmit="return confirm('Create login accounts for the ticked staff? Temporary passwords are shown once on the next screen.')">
            @csrf
            <div class="card-header">
                <h2 class="font-semibold">{{ number_format($records->total()) }} in service without a login</h2>
                <button class="btn-primary btn-sm" @disabled($records->isEmpty())>Create accounts for ticked staff</button>
            </div>
            @error('staff_record_ids')<p class="form-error px-4 pt-2">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr>
                        <th class="w-8"><input type="checkbox" class="rounded border-gray-300" x-model="all" @change="$root.querySelectorAll('input[name=\'staff_record_ids[]\']').forEach(c => c.checked = all)" aria-label="Tick all on this page"></th>
                        <th>Name</th><th class="hidden sm:table-cell">File no.</th><th class="hidden md:table-cell">Posting</th><th class="hidden md:table-cell">Email on record</th><th></th>
                    </tr></thead>
                    <tbody>
                    @forelse($records as $r)
                        <tr>
                            <td><input type="checkbox" name="staff_record_ids[]" value="{{ $r->id }}" class="rounded border-gray-300" aria-label="Tick {{ $r->displayName() }}"></td>
                            <td><a href="{{ route('hr.staff.show', $r) }}" class="font-medium text-brand-800 hover:underline">{{ $r->formalName() }}</a><div class="text-xs text-gray-500">{{ $r->designation ?: $r->rank->label() }}</div></td>
                            <td class="hidden font-mono text-xs sm:table-cell">{{ $r->file_number }}</td>
                            <td class="hidden md:table-cell">{{ $r->unitLabel() }}</td>
                            <td class="hidden text-xs md:table-cell">{{ $r->email ?: '—' }}</td>
                            <td class="text-right"><a href="{{ route('admin.users.create', ['staff' => $r->id]) }}" class="text-sm text-brand-700 hover:underline">Create with roles…</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">Everyone in service has a login.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        <div>{{ $records->links() }}</div>
    </div>
</x-app-layout>
