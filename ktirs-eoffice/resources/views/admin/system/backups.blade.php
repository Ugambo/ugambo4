<x-app-layout title="Backups">
    <x-slot name="header">Backups</x-slot>

    <div class="mx-auto max-w-5xl space-y-6">
        <div class="card">
            <div class="card-body space-y-3 text-sm text-gray-700">
                <p>A backup holds the whole database and every stored file (scans, attachments, signatures, signed PDFs, photos). One is made every night at 01:30 and kept for {{ $keepDays }} days.</p>
                <ul class="list-disc space-y-1 pl-5">
                    <li>{!! $encrypted ? 'Backups are <strong>encrypted</strong> (AES-256). Keep the backup password safe: without it a backup cannot be restored.' : '<strong>Backups are not encrypted.</strong> Anyone with a copy can read every document. Set EOFFICE_BACKUP_PASSWORD on the server.' !!}</li>
                    <li>{!! $copyTo ? 'Each backup is also copied to <code>'.e($copyTo).'</code>.' : 'Backups are kept <strong>on this server only</strong>. Download one each week and keep it somewhere else (an encrypted drive in a locked cabinet), so a server failure does not lose everything.' !!}</li>
                    <li>Restoring is done on the server by ICT: <code>php artisan eoffice:restore &lt;file&gt;</code> (see DEPLOY.md).</li>
                </ul>
                @if(! empty($status))
                    <p @class(['rounded-md border px-3 py-2', 'border-green-200 bg-green-50 text-green-900' => ! empty($status['ok']), 'border-red-200 bg-red-50 text-red-900' => empty($status['ok'])])>
                        Last attempt {{ \Illuminate\Support\Carbon::parse($status['at'])->format('j M Y, g:i a') }}:
                        @if(! empty($status['ok']))
                            done in {{ $status['seconds'] }} s ({{ number_format($status['tables']) }} tables, {{ number_format($status['files']) }} files).
                        @else
                            <strong>failed</strong>: {{ $status['error'] ?? 'unknown error' }}
                        @endif
                    </p>
                @endif
                <form method="POST" action="{{ route('admin.backups.store') }}" class="flex flex-wrap items-center gap-3">
                    @csrf
                    @if($requested)
                        <span class="text-gray-600">A backup was asked for by {{ $requested['by'] ?? 'someone' }} {{ isset($requested['at']) ? \Illuminate\Support\Carbon::parse($requested['at'])->diffForHumans() : '' }}. It starts within a minute; refresh to see it.</span>
                    @else
                        <button class="btn-primary">Back up now</button>
                        <span class="text-gray-500">Starts within a minute; a large one takes several minutes.</span>
                    @endif
                </form>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="card-header"><h2 class="font-semibold">Backups on this server</h2></div>
            @if(empty($backups))
                <p class="card-body text-sm text-gray-500">No backups yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>Made</th><th>File</th><th class="text-right">Size</th><th></th></tr></thead>
                        <tbody>
                        @foreach($backups as $b)
                            <tr>
                                <td class="whitespace-nowrap">{{ $b['created_at']->format('j M Y, g:i a') }} <span class="text-gray-500">({{ $b['created_at']->diffForHumans() }})</span></td>
                                <td class="font-mono text-xs">{{ $b['name'] }}</td>
                                <td class="whitespace-nowrap text-right">{{ \Illuminate\Support\Number::fileSize($b['size'], 1) }}</td>
                                <td class="text-right"><a href="{{ route('admin.backups.download', $b['name']) }}" class="btn-secondary">Download</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">Downloading asks for your password again and is recorded in the audit log.</p>
            @endif
        </div>
    </div>
</x-app-layout>
