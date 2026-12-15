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

        <div class="card overflow-hidden">
            <div class="card-header flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">Text messages (SMS)</h2>
                <form method="POST" action="{{ route('admin.health.sms-test') }}">
                    @csrf
                    <button class="btn-secondary text-xs">Send a test text to me</button>
                </form>
            </div>
            <div class="space-y-1 px-4 py-3 text-sm text-gray-700">
                <p>
                    @if(! $sms['enabled'])
                        Text messages are <strong>switched off</strong> (SMS_ENABLED=false).
                    @elseif($sms['driver'] === 'http')
                        Texts go out through the <strong>SMS gateway</strong> set in .env (SMS_HTTP_URL).
                    @else
                        The driver is <strong>log</strong>: texts are written to the log only and nothing leaves the server. Set SMS_DRIVER=http and the gateway details in .env to send real texts.
                    @endif
                </p>
                <p>{{ $sms['opted_in'] }} active {{ Str::plural('user', $sms['opted_in']) }} asked for text alerts on their profile.
                    @if($sms['failed_week'] > 0)<span class="font-medium text-red-700">{{ $sms['failed_week'] }} failed in the last week.</span>@endif
                </p>
            </div>
            @if($sms['recent']->isNotEmpty())
                <div class="overflow-x-auto border-t border-gray-100">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                            <tr><th class="px-4 py-2">When</th><th class="px-4 py-2">To</th><th class="px-4 py-2">Message</th><th class="px-4 py-2">Result</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($sms['recent'] as $m)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-2 text-gray-500">{{ $m->created_at->format('j M, H:i') }}</td>
                                    <td class="whitespace-nowrap px-4 py-2">{{ $m->user?->name ?? '—' }}<div class="text-xs text-gray-500">{{ $m->to }}</div></td>
                                    <td class="px-4 py-2 text-gray-700">{{ Str::limit($m->body, 90) }}</td>
                                    <td class="whitespace-nowrap px-4 py-2">
                                        <span @class(['badge', 'bg-green-100 text-green-800' => $m->status === 'sent', 'bg-gray-100 text-gray-700' => $m->status === 'logged' || $m->status === 'pending', 'bg-red-100 text-red-800' => $m->status === 'failed'])>{{ ucfirst($m->status) }}</span>
                                        @if($m->error)<div class="text-xs text-red-700">{{ Str::limit($m->error, 60) }}</div>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
