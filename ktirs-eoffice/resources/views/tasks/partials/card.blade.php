@php $me = auth()->user(); $doer = \App\Support\DirectiveAccess::doesTask($me, $t); @endphp
<div class="rounded-md border border-gray-200 bg-white p-3 text-sm shadow-sm">
    <a href="{{ route('tasks.show', $t) }}" class="font-semibold text-gray-900 hover:text-brand-700">{{ $t->title }}</a>
    <div class="mt-1 flex flex-wrap items-center gap-1 text-xs text-gray-500">
        <span class="font-mono">{{ $t->number }}</span>
        @if($t->urgency->value !== 'normal')<span class="badge {{ $t->urgency->badgeClasses() }}">{{ $t->urgency->label() }}</span>@endif
        @if($t->directive_assignment_id)<span class="badge bg-brand-50 text-brand-800">Directive</span>@endif
    </div>
    <div class="mt-1 text-xs text-gray-600">
        @if($t->isPersonal()) My own
        @elseif($t->assigned_to === $me->id) From {{ $t->assigner->name }}
        @else {{ $t->assignee->name }} @endif
        @if($t->due_on) · <span @class(['font-semibold text-red-700' => $t->isOverdue()])>due {{ $t->due_on->format('j M') }}</span>@endif
    </div>
    @if($t->status->value === 'in_progress' && $t->progress)
        <div class="mt-2 h-1 w-full overflow-hidden rounded bg-gray-100"><div class="h-full bg-brand-600" style="width: {{ $t->progress }}%"></div></div>
    @endif
    @if($doer && in_array($t->status->value, ['todo', 'in_progress'], true))
        <form method="POST" action="{{ route('tasks.progress', $t) }}" class="mt-2 flex gap-1">
            @csrf
            @if($t->status->value === 'todo')<button name="step" value="start" class="btn-secondary btn-sm">Start</button>@endif
            @if($t->isPersonal())<button name="step" value="done" class="btn-secondary btn-sm"><x-icon name="check" class="h-3.5 w-3.5" /> Done</button>
            @else<a href="{{ route('tasks.show', $t) }}#steps" class="btn-secondary btn-sm">Report done</a>@endif
        </form>
    @endif
</div>
