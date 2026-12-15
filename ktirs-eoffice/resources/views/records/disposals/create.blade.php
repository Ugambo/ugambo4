<x-app-layout title="New disposal list">
    <x-slot name="header">New disposal list</x-slot>
    @include('records.nav')

    <form method="POST" action="{{ route('records.disposals.store') }}" class="space-y-5">
        @csrf
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Files whose retention period has run</h2></div>
            @error('file_ids')<p class="form-error px-4 pt-3">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th class="w-8"></th><th>File</th><th>Kind</th><th>Closed</th><th>Due</th><th></th></tr></thead>
                    <tbody>
                        @forelse($candidates as ['file' => $f, 'why' => $why])
                            <tr @class(['opacity-60' => $why])>
                                <td><input type="checkbox" name="file_ids[]" value="{{ $f->id }}" @disabled($why) @checked(! $why && (in_array($f->id, $chosen, true) || in_array($f->id, array_map('intval', old('file_ids', [])), true))) class="rounded border-gray-300" aria-label="Choose {{ $f->file_number }}"></td>
                                <td><a href="{{ route('files.show', $f) }}" class="font-medium text-brand-800 hover:underline">{{ $f->file_number }}</a><span class="block text-xs text-gray-600">{{ $f->title }}</span></td>
                                <td class="text-sm">{{ $f->category->label() }}</td>
                                <td class="text-sm">{{ $f->closed_on?->format('j M Y') }}</td>
                                <td class="text-sm">{{ $f->retention_due_on?->format('j M Y') }}</td>
                                <td class="text-xs text-gray-500">{{ $why ? 'Cannot be destroyed: '.$why : '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-sm text-gray-500">No closed file has reached the end of its retention period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($candidates->isNotEmpty())
            <div class="card card-body grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label for="reason" class="form-label">Reason <span class="text-red-600">*</span></label>
                    <textarea id="reason" name="reason" rows="3" maxlength="2000" required class="form-input" placeholder="e.g. Routine administrative files closed in 2019; retention period of 5 years has run; no further use.">{{ old('reason') }}</textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-form.select name="method" label="Method" :options="$methods" value="shredding" required />
                <div class="sm:col-span-3"><button class="btn-primary">Send for approval</button></div>
            </div>
        @endif
    </form>
</x-app-layout>
