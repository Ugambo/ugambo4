<x-app-layout title="Keys register">
    <x-slot name="header">Keys register</x-slot>
    @include('security.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Tag, room or place" class="form-input"></div>
        <div><label for="show" class="form-label">Show</label>
            <select id="show" name="show" class="form-input">
                @foreach(['all' => 'All in use', 'out' => 'Signed out now', 'late' => 'Out past the time', 'lost' => 'Lost', 'retired' => 'No longer in use'] as $v => $l)<option value="{{ $v }}" @selected($filters['show'] === $v)>{{ $l }}</option>@endforeach
            </select></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Key</th><th>Where it is</th><th>Due back</th>@if($officer)<th>Action</th>@endif</tr></thead>
                    <tbody>
                    @forelse($keys as $k)
                        @php $out = $k->currentIssue; @endphp
                        <tr>
                            <td class="min-w-48"><span class="font-mono text-xs font-semibold">{{ $k->tag }}</span> {{ $k->label }}
                                <div class="text-xs text-gray-500">{{ $k->location }}{{ $k->copies > 1 ? ' · '.$k->copies.' copies' : '' }}{{ $k->spare_held_by ? ' · spare: '.$k->spare_held_by : '' }}</div>
                                @if($manager)<a href="{{ route('security.keys.index', ['edit' => $k->id] + request()->query()) }}#keyform" class="text-xs text-brand-700 hover:underline">Edit</a>@endif</td>
                            <td class="min-w-40">
                                @if($k->lost_at)<span class="badge bg-red-100 text-red-800">Lost {{ $k->lost_at->format('j M Y') }}</span>
                                @elseif($out)<span class="font-medium">{{ $out->holder?->name }}</span><div class="text-xs text-gray-500">since {{ $out->issued_at->isToday() ? $out->issued_at->format('H:i') : $out->issued_at->format('j M, H:i') }} · by {{ $out->issuer?->name }}</div>
                                @else<span class="badge bg-brand-100 text-brand-800">In the key box</span>@endif
                            </td>
                            <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $out?->isLate()])>{{ $out ? ($out->due_back_at->isToday() ? $out->due_back_at->format('H:i') : $out->due_back_at->format('j M, H:i')) : '—' }}</td>
                            @if($officer)
                                <td class="min-w-56">
                                    @if($out)
                                        <div class="flex flex-wrap items-center gap-2">
                                            <form method="POST" action="{{ route('security.keys.returned', $out) }}">@csrf<button class="btn-primary btn-sm">Returned</button></form>
                                            <details class="text-xs"><summary class="cursor-pointer text-red-700">Lost?</summary>
                                                <form method="POST" action="{{ route('security.keys.lost', $out) }}" class="mt-1 flex gap-1">@csrf<input name="note" required maxlength="200" aria-label="What happened" placeholder="What happened" class="form-input py-1 text-xs"><button class="btn-secondary btn-sm">Record</button></form>
                                            </details>
                                        </div>
                                    @elseif(! $k->lost_at && $k->is_active)
                                        <form method="POST" action="{{ route('security.keys.issue', $k) }}" class="flex flex-wrap gap-1">@csrf
                                            <select name="issued_to" required aria-label="To" class="form-input min-w-36 flex-1 py-1 text-sm"><option value="">Sign out to…</option>@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                                            <button class="btn-secondary btn-sm">Sign out</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-500">No keys here.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                <div class="px-4 py-3">{{ $keys->links() }}</div>
                @error('issued_to')<p class="form-error px-4 pb-3">{{ $message }}</p>@enderror
            </section>
            @if($officer)<p class="text-sm text-gray-600">A key signed out now is due back by {{ $due->isToday() ? $due->format('H:i').' today' : $due->format('H:i').' tomorrow' }} (the time is set in Settings).</p>@endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Latest movements</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($recent as $r)
                        <li class="flex flex-wrap justify-between gap-2 px-4 py-2"><span><span class="font-mono text-xs">{{ $r->key?->tag }}</span> to {{ $r->holder?->name }}, {{ $r->issued_at->format('j M, H:i') }}</span>
                            <span class="text-xs text-gray-500">{{ $r->lost ? 'Lost' : ($r->returned_at ? 'Back '.$r->returned_at->format('j M, H:i').($r->returned_at->gt($r->due_back_at) ? ' (late)' : '') : 'Still out') }}</span></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">Nothing yet.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        @if($manager)
            <aside class="order-first min-w-0 lg:order-none">
                <form method="POST" id="keyform" action="{{ $edit ? route('security.keys.update', $edit) : route('security.keys.store') }}" class="card card-body space-y-3 text-sm lg:sticky lg:top-4">@csrf
                    @if($edit) @method('PUT') @endif
                    <p class="font-semibold">{{ $edit ? 'Edit key '.$edit->tag : 'Add a key' }}</p>
                    <x-form.input name="tag" label="Tag" :value="$edit?->tag" maxlength="30" required placeholder="e.g. K-014" />
                    <x-form.input name="label" label="Opens" :value="$edit?->label" maxlength="150" required placeholder="e.g. Registry store" />
                    <x-form.input name="location" label="Where (block, floor)" :value="$edit?->location" maxlength="200" />
                    <x-form.input name="copies" type="number" min="1" max="50" label="Copies" :value="$edit?->copies ?? 1" required />
                    <x-form.input name="spare_held_by" label="Spare kept by" :value="$edit?->spare_held_by" maxlength="150" />
                    <div><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" maxlength="500" class="form-input">{{ old('notes', $edit?->notes) }}</textarea></div>
                    @if($edit)
                        <x-form.checkbox name="is_active" label="In use" :checked="$edit->is_active" />
                        @if($edit->lost_at)<x-form.checkbox name="found" label="Found, or a new key cut: back in use" />@endif
                    @endif
                    <div class="flex gap-2"><button class="btn-primary btn-sm">{{ $edit ? 'Save' : 'Add' }}</button>@if($edit)<a href="{{ route('security.keys.index') }}" class="btn-secondary btn-sm">Cancel</a>@endif</div>
                </form>
            </aside>
        @endif
    </div>
</x-app-layout>
