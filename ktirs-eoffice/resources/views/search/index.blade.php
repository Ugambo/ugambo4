<x-app-layout title="Search">
    <x-slot name="header">Search</x-slot>

    <form method="GET" action="{{ route('search.index') }}" class="card card-body mb-6">
        <div class="flex flex-col gap-3 sm:flex-row">
            <label for="q" class="sr-only">Search for</label>
            <input id="q" name="q" value="{{ $term }}" maxlength="100" autofocus class="form-input mt-0 flex-1" placeholder="Reference, subject, file number, name, TIN, words in a letter or a scanned paper…">
            <label for="in" class="sr-only">Where</label>
            <select id="in" name="in" class="form-input mt-0 sm:w-56">
                <option value="">Everywhere</option>
                @foreach($labels as $key => $label)<option value="{{ $key }}" @selected($in === $key)>{{ $label }}</option>@endforeach
            </select>
            <button class="btn-primary"><x-icon name="search" class="h-4 w-4" /> Search</button>
        </div>
        <p class="form-help mt-2">Every word you type must appear. Letters, files and papers are searched by their words too, including the text read from attached scans. You only see what you could open from each module.
            <a href="{{ route('search.documents', ['q' => $term ?: null]) }}" class="text-brand-700 underline">Search documents with filters</a></p>
    </form>

    @if($tooShort)
        <p class="text-sm text-gray-600">Type at least {{ \App\Services\Records\GlobalSearch::MIN_LENGTH }} letters.</p>
    @elseif($term !== '' && ! $groups)
        <div class="card card-body text-center text-sm text-gray-600">Nothing found for “{{ $term }}”{{ $in ? ' in '.$labels[$in] : '' }}.</div>
    @elseif($groups)
        <p class="mb-3 text-sm text-gray-600">{{ number_format(array_sum(array_column($groups, 'count'))) }} found for “{{ $term }}”.</p>
        @if(! $in && count($groups) > 1)
            <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="Results by module">
                @foreach($groups as $g)<a href="#group-{{ $g['key'] }}" class="rounded-full border border-gray-300 bg-white px-3 py-1 hover:border-brand-600">{{ $g['label'] }} <span class="text-gray-500">{{ number_format($g['count']) }}</span></a>@endforeach
            </nav>
        @endif
        <div class="space-y-5">
            @foreach($groups as $g)
                <section id="group-{{ $g['key'] }}" class="card">
                    <div class="card-header flex items-center gap-2">
                        <x-icon :name="$g['icon']" class="h-4 w-4 text-brand-700" />
                        <h2 class="font-semibold">{{ $g['label'] }}</h2>
                        <span class="text-sm text-gray-500">{{ number_format($g['count']) }}</span>
                        @if(! $in && $g['count'] > count($g['results']))
                            <a href="{{ route('search.index', ['q' => $term, 'in' => $g['key']]) }}" class="ml-auto text-sm text-brand-700 hover:underline">Show more</a>
                        @endif
                    </div>
                    <ul class="divide-y divide-gray-100">
                        @foreach($g['results'] as $r)
                            <li class="px-4 py-3 sm:px-6">
                                <div class="flex flex-wrap items-baseline gap-2">
                                    @if($r['url'])
                                        <a href="{{ $r['url'] }}" class="font-medium text-brand-800 hover:underline">{{ $r['title'] }}</a>
                                    @else
                                        <span class="font-medium">{{ $r['title'] }}</span>
                                    @endif
                                    @if($r['badge'])<span class="badge bg-red-100 text-red-800">{{ $r['badge'] }}</span>@endif
                                </div>
                                @if($r['meta'])<p class="text-xs text-gray-500">{{ $r['meta'] }}</p>@endif
                                @if($r['snippet'])<p class="mt-1 text-sm text-gray-700">{!! \App\Support\SearchHighlight::mark($r['snippet'], $term) !!}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                    @if($g['more'])
                        <div class="border-t border-gray-100 px-4 py-2 text-right text-sm sm:px-6"><a href="{{ $g['more'] }}" class="text-brand-700 hover:underline">Open in {{ $g['label'] }} →</a></div>
                    @endif
                </section>
            @endforeach
        </div>
    @else
        <div class="card card-body text-sm text-gray-600">
            Search documents, incoming and outgoing letters, files and the papers in them, the dispatch register, circulars, meetings, people and, where you work with them, taxpayers, service cases, legal matters, purchase requests and help desk requests.
        </div>
    @endif
</x-app-layout>
