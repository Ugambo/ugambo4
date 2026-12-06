<x-app-layout title="Staff strength">
    <x-slot name="header">Staff strength (in service)</x-slot>
    @include('hr.reports.nav')

    @php $sum = fn ($key) => $rows->sum($key); @endphp
    <div class="mb-3 flex justify-end"><a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a></div>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Directorate</th><th class="text-right">Total</th><th class="text-right">M</th><th class="text-right">F</th>
                    @foreach($ranks as $r)<th class="hidden text-right md:table-cell">{{ $r->shortLabel() }}</th>@endforeach
                    <th class="hidden text-right lg:table-cell">GL 1–6</th><th class="hidden text-right lg:table-cell">GL 7–12</th><th class="hidden text-right lg:table-cell">GL 13–17</th>
                    <th class="text-right">No login</th>
                </tr>
            </thead>
            <tbody>
            @forelse($rows as $row)
                <tr>
                    <td class="font-medium">{{ $row['name'] }}</td><td class="text-right font-semibold">{{ $row['total'] }}</td><td class="text-right">{{ $row['male'] }}</td><td class="text-right">{{ $row['female'] }}</td>
                    @foreach($ranks as $r)<td class="hidden text-right md:table-cell">{{ $row['ranks'][$r->value] ?: '·' }}</td>@endforeach
                    <td class="hidden text-right lg:table-cell">{{ $row['junior'] }}</td><td class="hidden text-right lg:table-cell">{{ $row['middle'] }}</td><td class="hidden text-right lg:table-cell">{{ $row['senior'] }}</td>
                    <td @class(['text-right', 'font-semibold text-gold-700' => $row['no_account']])>{{ $row['no_account'] }}</td>
                </tr>
            @empty
                <tr><td colspan="20" class="py-6 text-center text-gray-500">No staff records yet.</td></tr>
            @endforelse
            </tbody>
            @if($rows->isNotEmpty())
                <tfoot class="border-t-2 border-gray-300 font-semibold">
                    <tr>
                        <td class="px-3 py-2">All</td><td class="px-3 py-2 text-right">{{ $sum('total') }}</td><td class="px-3 py-2 text-right">{{ $sum('male') }}</td><td class="px-3 py-2 text-right">{{ $sum('female') }}</td>
                        @foreach($ranks as $r)<td class="hidden px-3 py-2 text-right md:table-cell">{{ $rows->sum(fn ($x) => $x['ranks'][$r->value]) }}</td>@endforeach
                        <td class="hidden px-3 py-2 text-right lg:table-cell">{{ $sum('junior') }}</td><td class="hidden px-3 py-2 text-right lg:table-cell">{{ $sum('middle') }}</td><td class="hidden px-3 py-2 text-right lg:table-cell">{{ $sum('senior') }}</td>
                        <td class="px-3 py-2 text-right">{{ $sum('no_account') }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</x-app-layout>
