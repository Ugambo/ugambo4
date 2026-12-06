@foreach($tables as $table)
    <section class="card mb-5">
        <div class="card-header"><h2 class="font-semibold">{{ $table['title'] }}</h2></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr>@foreach($table['columns'] as [$label, $align])<th @class(['text-right' => $align === 'right'])>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse($table['rows'] as $row)
                    <tr>
                        @foreach($row as $i => $cell)
                            <td @class(['text-right tabular-nums' => ($table['columns'][$i][1] ?? 'left') === 'right', 'whitespace-nowrap' => $i === 0])>
                                @if(is_array($cell))<a href="{{ $cell['url'] }}" @class(['text-brand-700 hover:underline', 'font-mono text-xs' => ! ($cell['plain'] ?? false)])>{{ $cell['text'] }}</a>@else{{ $cell }}@endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($table['columns']) }}" class="py-6 text-center text-gray-500">Nothing in this period.</td></tr>
                @endforelse
                </tbody>
                @if(! empty($table['foot']))
                    <tfoot><tr class="border-t-2 border-gray-300 font-semibold">@foreach($table['foot'] as $i => $cell)<td @class(['text-right tabular-nums' => ($table['columns'][$i][1] ?? 'left') === 'right'])>{{ $cell }}</td>@endforeach</tr></tfoot>
                @endif
            </table>
        </div>
        @if(! empty($table['note']))<p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">{{ $table['note'] }}</p>@endif
    </section>
@endforeach
