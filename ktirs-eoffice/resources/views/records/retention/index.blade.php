<x-app-layout title="Retention and archive">
    <x-slot name="header">Retention and archive</x-slot>
    @include('records.nav')

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach([
            ['Due now', $counts['overdue'], 'due', $counts['overdue'] ? 'text-red-700' : ''],
            ['Due within '.$noticeDays.' days', $counts['due'], 'due', ''],
            ['Open but dormant', $counts['dormant'], 'dormant', ''],
            ['In the archive', $counts['archived'], 'archived', ''],
            ['Destroyed', $counts['destroyed'], 'destroyed', ''],
        ] as [$label, $n, $v, $tone])
            <a href="{{ route('records.retention.index', ['view' => $v]) }}" class="card card-body block hover:border-brand-500">
                <p class="text-xs text-gray-500">{{ $label }}</p>
                <p class="text-2xl font-semibold {{ $tone }}">{{ number_format($n) }}</p>
            </a>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <div class="flex flex-wrap items-center gap-2">
                @foreach(['due' => 'Coming due', 'dormant' => 'Dormant open files', 'archived' => 'Archive', 'destroyed' => 'Destroyed'] as $v => $l)
                    <a href="{{ route('records.retention.index', ['view' => $v]) }}" @class(['rounded-md px-3 py-1.5 text-sm', 'bg-gray-900 text-white' => $view === $v, 'bg-white border border-gray-300 hover:border-gray-500' => $view !== $v])>{{ $l }}</a>
                @endforeach
                <form method="GET" class="ml-auto flex gap-2">
                    <input type="hidden" name="view" value="{{ $view }}">
                    <select name="category" class="form-input mt-0 py-1.5 text-sm" onchange="this.form.submit()">
                        <option value="">All kinds of file</option>
                        @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach
                    </select>
                    <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, title, box" class="form-input mt-0 w-40 py-1.5 text-sm">
                </form>
            </div>

            <p class="text-sm text-gray-600">
                @switch($view)
                    @case('due') Closed files whose retention period has run, or runs within {{ $noticeDays }} days. Do what the rule says: archive, review (keep longer or archive), or put on a disposal list for the Executive Chairman's approval. @break
                    @case('dormant') Open files with no new folio for {{ $dormantYears }} years or more. Close those no longer in use so the retention period can start. @break
                    @case('archived') Files sent to the archive, with their box and shelf. They can still be requested and read. @break
                    @case('destroyed') Files destroyed under an approved disposal. Their register entries and electronic folios remain. @break
                @endswitch
            </p>

            <div class="card overflow-x-auto">
                <table class="table">
                    <thead><tr>
                        <th>File</th><th>Kind</th>
                        <th>{{ match($view) { 'due' => 'Due', 'dormant' => 'Last change', 'archived' => 'Archived', default => 'Disposal' } }}</th>
                        <th>{{ $view === 'due' ? 'Rule' : ($view === 'archived' ? 'Box / location' : '') }}</th>
                        @if($view === 'due' && $manages)<th></th>@endif
                    </tr></thead>
                    <tbody>
                        @forelse($files as $f)
                            @php $rule = $rulesByCategory[$f->category->value] ?? null; @endphp
                            <tr class="align-top">
                                <td>
                                    <a href="{{ route('files.show', $f) }}" class="font-medium text-brand-800 hover:underline">{{ $f->file_number }}</a>
                                    <span class="block text-xs text-gray-600">{{ $f->title }}</span>
                                    @if($f->holder)<span class="block text-xs text-gold-800">With {{ $f->holder->name }}</span>@endif
                                </td>
                                <td class="text-sm">{{ $f->category->label() }} <span class="block text-xs text-gray-500">{{ $f->directorate?->abbreviation }}</span></td>
                                <td class="whitespace-nowrap text-sm">
                                    @switch($view)
                                        @case('due')
                                            <span @class(['font-semibold text-red-700' => $f->retention_due_on->lte(today())])>{{ $f->retention_due_on->format('j M Y') }}</span>
                                            <span class="block text-xs text-gray-500">Closed {{ $f->closed_on?->format('j M Y') }}{{ $f->reviewed_on ? ' · reviewed '.$f->reviewed_on->format('j M Y') : '' }}</span>
                                            @break
                                        @case('dormant') {{ $f->updated_at->format('j M Y') }} @break
                                        @case('archived') {{ $f->archived_on?->format('j M Y') }} @break
                                        @default
                                            @if($f->disposal)<a href="{{ route('records.disposals.show', $f->disposal) }}" class="text-brand-700 hover:underline">{{ $f->disposal->reference }}</a>@endif
                                    @endswitch
                                </td>
                                <td class="text-sm">
                                    @if($view === 'due' && $rule)<span class="badge {{ $rule->action->badgeClasses() }}">{{ $rule->action->shortLabel() }}</span>@endif
                                    @if($view === 'archived')Box {{ $f->archive_box }}<span class="block text-xs text-gray-500">{{ $f->archive_location }}</span>@endif
                                </td>
                                @if($view === 'due' && $manages)
                                    <td class="min-w-[14rem]">
                                        @if($f->retention_due_on->lte(today()))
                                            <details class="text-sm" @if($errors->any() && (int) old('file_id') === $f->id) open @endif>
                                                <summary class="cursor-pointer text-brand-700">Act on it</summary>
                                                <form method="POST" action="{{ route('records.retention.archive', $f) }}" class="mt-2 space-y-2 rounded border border-gray-200 p-2">
                                                    @csrf <input type="hidden" name="file_id" value="{{ $f->id }}">
                                                    <p class="text-xs font-semibold">Send to the archive</p>
                                                    <input name="box" required maxlength="60" placeholder="Box number" class="form-input mt-0 py-1 text-sm">
                                                    <input name="archive_location" maxlength="150" placeholder="Room / shelf (optional)" class="form-input mt-0 py-1 text-sm">
                                                    <button class="btn-secondary btn-sm">Archive</button>
                                                </form>
                                                @if($rule?->action !== \App\Enums\RetentionAction::Archive)
                                                    <form method="POST" action="{{ route('records.retention.keep', $f) }}" class="mt-2 space-y-2 rounded border border-gray-200 p-2">
                                                        @csrf <input type="hidden" name="file_id" value="{{ $f->id }}">
                                                        <p class="text-xs font-semibold">Keep it longer</p>
                                                        <input name="years" type="number" min="1" max="50" value="2" class="form-input mt-0 w-20 py-1 text-sm">
                                                        <input name="note" required maxlength="500" placeholder="Why (e.g. case still running)" class="form-input mt-0 py-1 text-sm">
                                                        <button class="btn-secondary btn-sm">Keep</button>
                                                    </form>
                                                    <a href="{{ route('records.disposals.create', ['file' => $f->id]) }}" class="mt-2 inline-block text-xs text-red-700 hover:underline">Propose for destruction…</a>
                                                @endif
                                            </details>
                                        @else
                                            <span class="text-xs text-gray-500">Not yet due</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-sm text-gray-500">No files here.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $files->links() }}
            @foreach(['box', 'years', 'note', 'archive_location'] as $field)@error($field)<p class="form-error">{{ $message }}</p>@enderror @endforeach
        </div>

        <div class="space-y-6">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Retention rules</h2></div>
                @if($setsRules)
                    <form method="POST" action="{{ route('records.retention.rules') }}" class="divide-y divide-gray-100">
                        @csrf @method('PUT')
                        @foreach($rules as $r)
                            <div class="space-y-1 px-4 py-3">
                                <p class="text-sm font-medium">{{ $r->category->label() }}</p>
                                <div class="flex items-center gap-2 text-sm">
                                    <input name="rules[{{ $r->category->value }}][retain_years]" type="number" min="1" max="100" value="{{ old('rules.'.$r->category->value.'.retain_years', $r->retain_years) }}" class="form-input mt-0 w-16 py-1" aria-label="Years">
                                    <span class="whitespace-nowrap text-gray-500">years, then</span>
                                    <select name="rules[{{ $r->category->value }}][action]" class="form-input mt-0 min-w-0 flex-1 py-1" aria-label="Then">
                                        @foreach(\App\Enums\RetentionAction::cases() as $a)<option value="{{ $a->value }}" @selected($r->action === $a)>{{ $a->shortLabel() }}</option>@endforeach
                                    </select>
                                </div>
                                <input name="rules[{{ $r->category->value }}][notes]" value="{{ $r->notes }}" maxlength="300" placeholder="Note (optional)" class="form-input mt-0 py-1 text-xs">
                            </div>
                        @endforeach
                        <div class="px-4 py-3">
                            <button class="btn-primary btn-sm">Save rules</button>
                            <p class="form-help">Years are counted from the day the file is closed. Archive: kept for good. Review: Registry decides when it comes due. Destroy: only after the Executive Chairman approves a disposal list.</p>
                        </div>
                    </form>
                @else
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($rules as $r)<li class="px-4 py-2">{{ $r->category->label() }}: {{ $r->retain_years }} years, then <span class="badge {{ $r->action->badgeClasses() }}">{{ $r->action->shortLabel() }}</span></li>@endforeach
                    </ul>
                @endif
            </section>

            <section class="card card-body text-sm">
                <h2 class="font-semibold">Searchable attachments</h2>
                <ul class="mt-2 space-y-1">
                    <li>Reading new attachments: <strong>{{ $ocr['enabled'] ? 'on' : 'off' }}</strong></li>
                    <li>Text PDFs and Word files: <strong>{{ $ocr['pdf'] ? 'read' : 'PDF reader not installed' }}</strong></li>
                    <li>Scans and photos (OCR): <strong>{{ $ocr['ocr'] ? 'read' : 'OCR not installed on the server' }}</strong></li>
                    <li>{{ number_format($ocr['searchable']) }} searchable · {{ number_format($ocr['pending']) }} waiting · {{ number_format($ocr['empty']) }} with no readable text</li>
                </ul>
                <p class="form-help">After OCR is installed, the server administrator reads older scans with <span class="font-mono">php artisan records:read-attachments --again</span>.</p>
            </section>
        </div>
    </div>
</x-app-layout>
