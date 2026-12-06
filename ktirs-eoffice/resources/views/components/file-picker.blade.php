{{-- Searches the files the user may put a document into. Submits name="{{ $name }}". --}}
{{-- confidentialWhen: an Alpine expression from the surrounding form (e.g. "conf") that limits the list to confidential files. --}}
@props(['name' => 'file_id', 'confidential' => false, 'required' => false, 'selected' => null, 'confidentialWhen' => null])
@php
    $chosen = $selected ? ['id' => $selected->id, 'number' => $selected->file_number, 'title' => $selected->title] : null;
    $confExpr = $confidentialWhen ?: ($confidential ? 'true' : 'false');
@endphp
<div x-data="{
        q: '', open: false, results: [], chosen: @js($chosen), loading: false, timer: null,
        search() {
            clearTimeout(this.timer);
            this.timer = setTimeout(async () => {
                this.loading = true;
                const url = @js(route('files.lookup')) + '?q=' + encodeURIComponent(this.q) + (({{ $confExpr }}) ? '&confidential=1' : '');
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                this.results = res.ok ? await res.json() : [];
                this.loading = false; this.open = true;
            }, 200);
        },
        choose(f) { this.chosen = f; this.open = false; this.q = ''; },
     }" class="relative" @click.outside="open = false">
    <input type="hidden" name="{{ $name }}" :value="chosen ? chosen.id : ''">
    <div x-show="chosen" class="flex items-center gap-2 rounded-md border border-brand-300 bg-brand-50 px-3 py-2 text-sm">
        <span class="min-w-0 flex-1"><span class="font-mono text-xs font-semibold" x-text="chosen?.number"></span> <span x-text="chosen?.title"></span></span>
        <button type="button" class="text-xs text-brand-700 hover:underline" @click="chosen = null; $nextTick(() => $refs.q.focus())">Change</button>
    </div>
    <input x-show="!chosen" x-ref="q" type="search" x-model="q" @focus="search()" @input="search()" autocomplete="off"
           class="form-input" placeholder="Type a file number, title or tag…" aria-label="Find a file" @if($required === true) :required="!chosen" @elseif($required) :required="!chosen && ({{ $required }})" @endif>
    <ul x-cloak x-show="open && !chosen" class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-md border border-gray-200 bg-white py-1 text-sm shadow-lg" role="listbox">
        <template x-for="f in results" :key="f.id">
            <li @click="choose(f)" class="cursor-pointer px-3 py-2 hover:bg-brand-50" role="option">
                <span class="font-mono text-xs font-semibold text-brand-800" x-text="f.number"></span>
                <span class="block" x-text="f.title"></span>
                <span class="block text-xs text-gray-500" x-text="f.detail"></span>
            </li>
        </template>
        <li x-show="!loading && results.length === 0" class="px-3 py-2 text-gray-500">No file you can add to matches. Your office P.A. or Registry opens new files.</li>
    </ul>
</div>
