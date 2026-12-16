{{-- Working papers on an audit's page. Needs $owner, $papers, $canPaper, $storeRoute, $gate (what waits for the reviews). --}}
@php $notReviewed = $papers->where('status', '!=', \App\Enums\PaperStatus::Reviewed)->count(); @endphp
<section class="card">
    <div class="card-header"><h2 class="font-semibold">Working papers</h2>
        <span class="text-sm text-gray-500">{{ $papers->count() }}@if($notReviewed) · {{ $notReviewed }} not yet reviewed @endif</span></div>
    <div class="overflow-x-auto"><table class="table">
        <thead><tr><th>Ref.</th><th>Paper</th><th>Prepared by</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($papers as $p)
            <tr>
                <td class="whitespace-nowrap"><a href="{{ route('working-papers.show', $p) }}" class="font-mono text-brand-700 hover:underline">{{ $p->reference }}</a></td>
                <td class="min-w-48">{{ $p->title }}@if($p->attachments->isNotEmpty())<div class="text-xs text-gray-500">{{ $p->attachments->count() }} schedule(s)</div>@endif</td>
                <td>{{ $p->preparer?->name }}<div class="text-xs text-gray-500">{{ $p->created_at->format('j M Y') }}</div></td>
                <td class="whitespace-nowrap"><span class="badge {{ $p->status->badgeClasses() }}">{{ $p->status->label() }}</span></td>
            </tr>
        @empty
            <tr><td colspan="4" class="py-4 text-center text-gray-500">No working papers yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($notReviewed && (string) \App\Models\Setting::get($owner instanceof \App\Models\AuditEngagement ? 'internal_audit_papers_reviewed' : 'tax_audit_papers_reviewed', '1') === '1')
        <p class="border-t border-gray-100 px-4 py-2 text-xs text-gold-900">Every paper must be reviewed before {{ $gate }}.</p>
    @endif
    @if($canPaper)
        <details class="border-t border-gray-100 px-4 py-3 text-sm">
            <summary class="cursor-pointer font-medium text-brand-700">Start a working paper</summary>
            <form method="POST" action="{{ $storeRoute }}" enctype="multipart/form-data" class="mt-3 space-y-3">@csrf
                @include('working-papers.fields', ['paper' => null])
                <button class="btn-primary btn-sm">Save the paper</button>
            </form>
        </details>
    @endif
</section>
