@php $u = auth()->user(); @endphp
<nav class="mb-5 flex flex-wrap gap-2 text-sm" aria-label="Records">
    <a href="{{ route('records.retention.index') }}" @class(['rounded-full px-3 py-1.5 border', 'bg-brand-700 text-white border-brand-700' => request()->routeIs('records.retention.*'), 'border-gray-300 bg-white hover:border-brand-600' => ! request()->routeIs('records.retention.*')])>Retention and archive</a>
    <a href="{{ route('records.disposals.index') }}" @class(['rounded-full px-3 py-1.5 border', 'bg-brand-700 text-white border-brand-700' => request()->routeIs('records.disposals.*'), 'border-gray-300 bg-white hover:border-brand-600' => ! request()->routeIs('records.disposals.*')])>Disposals</a>
    <a href="{{ route('records.templates.index') }}" class="rounded-full border border-gray-300 bg-white px-3 py-1.5 hover:border-brand-600">Letter templates</a>
    <a href="{{ route('files.index') }}" class="rounded-full border border-gray-300 bg-white px-3 py-1.5 hover:border-brand-600">File register</a>
</nav>
