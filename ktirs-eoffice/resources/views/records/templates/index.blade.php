<x-app-layout title="Letter and memo templates">
    <x-slot name="header">Letter and memo templates</x-slot>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Start a memo or letter from a standard text. Your name, office and the date are filled in; parts in [[double brackets]] are yours to complete before sending.</p>
        @if($canCreate)<a href="{{ route('records.templates.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New template</a>@endif
    </div>

    <section class="card mb-6">
        <div class="card-header"><h2 class="font-semibold">Templates you can use</h2></div>
        @if($offered->isEmpty())
            <p class="card-body text-sm text-gray-500">No templates yet.</p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach($offered as $t)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $t->name }} <span class="badge ml-1 {{ $t->document_type->badgeClasses() }}">{{ $t->document_type->label() }}</span></p>
                            <p class="text-xs text-gray-500">{{ $t->description ?: $t->subject }} · {{ $t->officeLabel() }}</p>
                        </div>
                        <a href="{{ route('documents.create', ['template' => $t->id]) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="h-3 w-3" /> Use</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($kept->isNotEmpty())
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Templates you keep</h2></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Name</th><th>Type</th><th>Office</th><th class="text-right">Used</th><th>Last changed</th><th></th></tr></thead>
                    <tbody>
                        @foreach($kept as $t)
                            <tr>
                                <td>{{ $t->name }} @unless($t->is_active)<span class="badge ml-1 bg-gray-200 text-gray-700">Not offered</span>@endunless</td>
                                <td>{{ $t->document_type->label() }}</td>
                                <td>{{ $t->officeLabel() }}</td>
                                <td class="text-right">{{ number_format($t->uses_count) }}</td>
                                <td class="text-xs text-gray-500">{{ $t->updated_at->format('j M Y') }}{{ $t->editor ? ' by '.$t->editor->name : '' }}</td>
                                <td class="whitespace-nowrap text-right">
                                    <a href="{{ route('records.templates.edit', $t) }}" class="text-sm text-brand-700 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('records.templates.destroy', $t) }}" class="ml-2 inline" onsubmit="return confirm('Remove this template?')">@csrf @method('DELETE')<button class="text-sm text-red-700 hover:underline">Remove</button></form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-app-layout>
