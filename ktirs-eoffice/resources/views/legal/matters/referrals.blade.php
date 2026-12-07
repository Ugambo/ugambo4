<x-app-layout title="Referrals from Tax Audit">
    <x-slot name="header">Referrals from Tax Audit</x-slot>
    @include('legal.partials.nav')

    <p class="mb-4 text-sm text-gray-600">Cases Tax Audit & Compliance has sent to Legal Services to recover, with no matter opened yet. Open a matter to take one on; Tax Audit is told how it goes. Payments made on these cases are recorded by Tax Audit on the case.</p>

    <section class="card mb-6">
        <div class="card-header"><h2 class="font-semibold">Audit cases</h2></div>
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Case</th><th>Taxpayer</th><th>Referred</th><th class="text-right">Outstanding (₦)</th><th>Led by</th><th></th></tr></thead>
            <tbody>
            @forelse($audits as $c)
                @php $balance = max(0, (float) $c->assessed_total - (float) $c->collected_total); @endphp
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('tax-audit.cases.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a></td>
                    <td class="min-w-48">{{ $c->taxpayer_name }}<div class="text-xs text-gray-500">{{ $c->tin ?? 'No TIN' }} · {{ $c->office?->name }}</div></td>
                    <td class="whitespace-nowrap">{{ $c->referred_on->format('j M Y') }}<div class="text-xs text-gray-500">{{ $c->referred_on->diffForHumans() }}</div></td>
                    <td class="text-right tabular-nums">{{ number_format($balance, 2) }}</td>
                    <td>{{ $c->lead?->name ?? '—' }}</td>
                    <td class="text-right"><a href="{{ route('legal.matters.create', ['audit_case' => $c->id]) }}" class="btn-primary btn-sm whitespace-nowrap">Open a matter</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No audit case is waiting.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Enforcement cases</h2></div>
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Case</th><th>Business</th><th>Finding</th><th class="text-right">Outstanding (₦)</th><th>Officer</th><th></th></tr></thead>
            <tbody>
            @forelse($enforcement as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('tax-audit.enforcement.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a></td>
                    <td class="min-w-48">{{ $c->business_name }}<div class="text-xs text-gray-500">{{ $c->address }}</div></td>
                    <td>{{ $c->finding->label() }}</td>
                    <td class="text-right tabular-nums">{{ number_format($c->outstanding(), 2) }}</td>
                    <td>{{ $c->officer?->name ?? '—' }}</td>
                    <td class="text-right"><a href="{{ route('legal.matters.create', ['enforcement_case' => $c->id]) }}" class="btn-primary btn-sm whitespace-nowrap">Open a matter</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No enforcement case is waiting.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</x-app-layout>
