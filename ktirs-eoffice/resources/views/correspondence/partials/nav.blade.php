@php $me = auth()->user(); $here = request('direction', 'owed'); @endphp
<nav class="mb-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Correspondence">
    @foreach(array_filter([
        ['Replies we owe', route('correspondence.index'), request()->routeIs('correspondence.index') && $here === 'owed'],
        ['Replies we await', route('correspondence.index', ['direction' => 'awaited']), request()->routeIs('correspondence.index') && $here === 'awaited'],
        \App\Support\CorrespondenceAccess::runsAny($me) ? ['Reports', route('correspondence.reports'), request()->routeIs('correspondence.reports')] : null,
    ]) as [$label, $url, $on])
        <a href="{{ $url }}" @class(['rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $on, 'text-gray-600 hover:text-gray-900' => ! $on]) @if($on) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
