<x-app-layout :title="$circular->reference ?? 'Draft circular'">
    <x-slot name="header">{{ $circular->isDraft() ? 'Draft circular' : 'Circular '.$circular->reference }}</x-slot>

    <div class="mx-auto max-w-5xl space-y-5">
        @if($circular->isWithdrawn())
            <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
                <strong>Withdrawn</strong> on {{ $circular->withdrawn_at->format('j M Y') }} by {{ $circular->withdrawer?->name }}: {{ $circular->withdrawal_reason }}. It is no longer in force.
            </div>
        @elseif($circular->isPublished() && $circular->isExpired())
            <div class="rounded-md border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">This circular was in force until {{ $circular->expires_on->format('j M Y') }}.</div>
        @endif

        @if($mine && $circular->isPublished() && $circular->requires_ack)
            <div class="card card-body flex flex-wrap items-center justify-between gap-3 {{ $mine->acknowledged_at ? 'border-l-4 border-brand-600' : 'border-l-4 border-gold-500' }}">
                @if($mine->acknowledged_at)
                    <p class="text-sm">You acknowledged this circular on {{ $mine->acknowledged_at->format('j M Y, H:i') }}.</p>
                @else
                    <p class="text-sm font-medium">Please confirm that you have read and understood this circular.</p>
                    <form method="POST" action="{{ route('circulars.acknowledge', $circular) }}">@csrf
                        <button class="btn-primary"><x-icon name="check" class="h-4 w-4" /> I acknowledge</button>
                    </form>
                @endif
            </div>
        @endif

        <article class="card">
            <div class="card-header flex-wrap gap-2">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold">{{ $circular->title }}</h2>
                    <p class="text-sm text-gray-600">
                        {{ $circular->issuer->name }}, {{ $circular->issuer->designation ?: $circular->issuer->rank->label() }}
                        · {{ $circular->published_at?->format('j F Y') ?? 'not yet published' }}
                        · To: {{ $circular->audienceLabel() }}
                    </p>
                </div>
                <span class="badge {{ $circular->status->badgeClasses() }}">{{ $circular->status->label() }}</span>
            </div>
            <div class="card-body">
                @if($circular->body)<div class="trix-content max-w-none">{!! $circular->body !!}</div>@else<p class="text-gray-500">No text.</p>@endif

                @if($circular->attachments->isNotEmpty())
                    <h3 class="mt-5 text-sm font-semibold">Attachments</h3>
                    <ul class="mt-1 space-y-1 text-sm">
                        @foreach($circular->attachments as $a)
                            <li>📎 <a href="{{ route('circulars.attachment', [$circular, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a> <span class="text-gray-500">({{ $a->humanSize() }})</span></li>
                        @endforeach
                    </ul>
                @endif

                <dl class="mt-5 grid grid-cols-1 gap-x-6 gap-y-2 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Reference</dt><dd class="font-mono">{{ $circular->reference ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">File</dt><dd>@if($circular->file)<a href="{{ route('files.show', $circular->file) }}" class="font-mono text-brand-700 hover:underline">{{ $circular->file->file_number }}</a> {{ $circular->file->title }}@else — @endif</dd></div>
                    <div><dt class="text-gray-500">Acknowledgment</dt><dd>{{ $circular->requires_ack ? 'Required from everyone' : 'Not asked for' }}</dd></div>
                    <div><dt class="text-gray-500">In force until</dt><dd>{{ $circular->expires_on?->format('j M Y') ?? 'Until withdrawn' }}</dd></div>
                    @if($circular->creator && ! $circular->creator->is($circular->issuer))
                        <div><dt class="text-gray-500">Written by</dt><dd>{{ $circular->creator->name }}</dd></div>
                    @endif
                    @if($circular->verification_code)
                        <div><dt class="text-gray-500">Verification code</dt><dd class="font-mono">{{ $circular->verification_code }}</dd></div>
                    @endif
                </dl>
            </div>
            <div class="flex flex-wrap gap-2 border-t border-gray-100 px-4 py-3">
                <a href="{{ route('circulars.pdf', $circular) }}" target="_blank" class="btn-secondary"><x-icon name="document" class="h-4 w-4" /> {{ $circular->isDraft() ? 'Preview PDF' : 'Signed PDF' }}</a>
                @if($canEdit)<a href="{{ route('circulars.edit', $circular) }}" class="btn-secondary">Edit draft</a>@endif
            </div>
        </article>

        @if($canPublish)
            <form method="POST" action="{{ route('circulars.publish', $circular) }}" class="card card-body space-y-3">
                @csrf
                <h3 class="font-semibold">Publish</h3>
                <p class="text-sm text-gray-600">Publishing signs it with your signature, gives it a reference and verification code, files it and sends it to {{ $circular->audienceLabel() }}.</p>
                @if(! $circular->file_id && \App\Models\Setting::requireFile())
                    <p class="text-sm text-red-700">Choose its file first: <a href="{{ route('circulars.edit', $circular) }}" class="underline">edit the draft</a>.</p>
                @endif
                <div>
                    <label class="form-label" for="signing_secret">{{ auth()->user()->hasSigningPin() ? 'Signing PIN (or your password)' : 'Your password' }}</label>
                    <input id="signing_secret" name="signing_secret" type="password" class="form-input max-w-xs" autocomplete="off" required>
                    @error('signing_secret')<p class="form-error">{{ $message }}</p>@enderror
                    @error('file_id')<p class="form-error">{{ $message }}</p>@enderror
                    @error('audience')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div><button class="btn-primary"><x-icon name="megaphone" class="h-4 w-4" /> Publish</button></div>
            </form>
        @endif

        @if($canTrack)
            <section class="card">
                <div class="card-header flex-wrap gap-2">
                    <h3 class="font-semibold">Who has {{ $circular->requires_ack ? 'acknowledged' : 'read' }} it</h3>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('circulars.readers', $circular) }}" class="btn-secondary">Export CSV</a>
                        @if($canRemind)
                            <form method="POST" action="{{ route('circulars.remind', $circular) }}">@csrf<button class="btn-secondary">Remind those who have not</button></form>
                        @endif
                    </div>
                </div>
                @php $done = $circular->requires_ack ? $stats['acknowledged'] : $stats['read']; $pct = $stats['total'] ? round($done / $stats['total'] * 100) : 0; @endphp
                <div class="card-body space-y-4">
                    <div>
                        <div class="flex justify-between text-sm"><span>{{ number_format($done) }} of {{ number_format($stats['total']) }}</span><span>{{ $pct }}%</span></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><div class="h-2 bg-brand-600" style="width: {{ $pct }}%"></div></div>
                        <p class="mt-1 text-xs text-gray-500">Read: {{ number_format($stats['read']) }}@if($circular->requires_ack) · Acknowledged: {{ number_format($stats['acknowledged']) }}@endif</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>Unit</th><th class="text-right">Sent to</th><th class="text-right">Read</th>@if($circular->requires_ack)<th class="text-right">Acknowledged</th>@endif</tr></thead>
                            <tbody>
                            @foreach($byDirectorate as $row)
                                <tr><td>{{ $row->unit }}</td><td class="text-right">{{ $row->total }}</td><td class="text-right">{{ $row->read_count }}</td>@if($circular->requires_ack)<td class="text-right">{{ $row->ack_count }}</td>@endif</tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div>
                        <h4 class="text-sm font-semibold">Not yet {{ $circular->requires_ack ? 'acknowledged' : 'read' }} ({{ number_format($pending->total()) }})</h4>
                        @if($pending->isEmpty())
                            <p class="mt-1 text-sm text-gray-500">Everyone has responded.</p>
                        @else
                            <ul class="mt-2 grid grid-cols-1 gap-1 text-sm sm:grid-cols-2">
                                @foreach($pending as $r)
                                    <li>{{ $r->user->name }} <span class="text-xs text-gray-500">{{ $r->user->directorate?->abbreviation ?? 'EC office' }}@if($r->read_at) · read, not acknowledged @endif @if($r->reminded_at) · reminded {{ $r->reminded_at->diffForHumans() }}@endif</span></li>
                                @endforeach
                            </ul>
                            <div class="mt-3">{{ $pending->links() }}</div>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        @if($canWithdraw)
            <details class="card card-body">
                <summary class="cursor-pointer text-sm font-medium text-red-700">Withdraw this circular</summary>
                <form method="POST" action="{{ route('circulars.withdraw', $circular) }}" class="mt-3 space-y-3">
                    @csrf
                    <textarea name="reason" rows="2" maxlength="500" class="form-input" required placeholder="Reason, e.g. Superseded by circular KTIRS/EC/CIR/2027/0004"></textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-danger">Withdraw</button>
                </form>
            </details>
        @endif
    </div>
</x-app-layout>
