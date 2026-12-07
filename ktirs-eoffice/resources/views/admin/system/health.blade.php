<x-app-layout title="System health">
    <x-slot name="header">System health</x-slot>

    <div class="mx-auto max-w-5xl space-y-6">
        <div @class(['rounded-md border px-4 py-3 text-sm',
            'border-green-200 bg-green-50 text-green-900' => $overall === 'ok',
            'border-gold-400 bg-gold-50 text-gold-900' => $overall === 'warn',
            'border-red-200 bg-red-50 text-red-900' => $overall === 'fail'])>
            @if($overall === 'ok')
                All checks passed.
            @elseif($overall === 'warn')
                {{ $counts['warn'] ?? 0 }} {{ Str::plural('warning', $counts['warn'] ?? 0) }}: worth fixing, see below.
            @else
                <strong>{{ $counts['fail'] }} {{ Str::plural('check', $counts['fail']) }} failed</strong>{{ ! empty($counts['warn']) ? ', '.$counts['warn'].' '.Str::plural('warning', $counts['warn']) : '' }}: fix these before relying on the e-Office.
            @endif
            The same checks run on the server with <code>php artisan eoffice:check</code>.
        </div>

        @foreach($groups as $group => $checks)
            <div class="card overflow-hidden">
                <div class="card-header"><h2 class="font-semibold">{{ $group }}</h2></div>
                <ul class="divide-y divide-gray-100">
                    @foreach($checks as $c)
                        <li class="flex flex-col gap-1 px-4 py-2.5 text-sm sm:flex-row sm:items-start sm:gap-4">
                            <span @class(['badge w-16 shrink-0 justify-center',
                                'bg-green-100 text-green-800' => $c['status'] === 'ok',
                                'bg-gold-100 text-gold-900' => $c['status'] === 'warn',
                                'bg-red-100 text-red-800' => $c['status'] === 'fail'])>{{ ['ok' => 'OK', 'warn' => 'Warning', 'fail' => 'Failed'][$c['status']] }}</span>
                            <span class="w-52 shrink-0 font-medium text-gray-900">{{ $c['name'] }}</span>
                            <span class="text-gray-600">{{ $c['detail'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</x-app-layout>
