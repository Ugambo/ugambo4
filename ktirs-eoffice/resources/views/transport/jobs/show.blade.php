<x-app-layout :title="$job->number">
    <x-slot name="header">{{ $job->kind->label() }}: {{ $job->vehicle->plate_number }}</x-slot>
    @include('transport.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $job->number }}</span>
        <span @class(['badge', 'bg-blue-100 text-blue-800' => $job->isOpen(), 'bg-gray-100 text-gray-700' => ! $job->isOpen()])>{{ $job->isOpen() ? 'Open' : 'Closed' }}</span>
        @if($job->isOpen() && $job->off_road)<span class="badge bg-gold-100 text-gold-900">Off the road</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Vehicle</dt><dd><a href="{{ route('transport.fleet.show', $job->vehicle) }}" class="text-brand-700 hover:underline">{{ $job->vehicle->label() }}</a></dd></div>
                <div><dt class="text-gray-500">Workshop</dt><dd>{{ $job->workshop ?? '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-500">What is to be done</dt><dd class="whitespace-pre-line">{{ $job->description }}</dd></div>
                <div><dt class="text-gray-500">Opened</dt><dd>{{ $job->opened_on->format('j M Y') }} by {{ $job->recorder->name }}</dd></div>
                <div><dt class="text-gray-500">Odometer</dt><dd>{{ $job->odometer ? number_format($job->odometer).' km' : '—' }}</dd></div>
                @unless($job->isOpen())
                    <div class="border-t border-gray-100 pt-3"><dt class="text-gray-500">Closed</dt><dd>{{ $job->closed_on->format('j M Y') }} by {{ $job->closer?->name }} ({{ $job->days() }} day(s))</dd></div>
                    <div class="border-t border-gray-100 pt-3"><dt class="text-gray-500">Cost</dt><dd>{{ $job->cost !== null ? '₦'.number_format((float) $job->cost, 2) : '—' }}{{ $job->payment_ref ? ' · '.$job->payment_ref : '' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Work done</dt><dd class="whitespace-pre-line">{{ $job->work_done }}</dd></div>
                @endunless
            </dl>
        </section>

        @if($officer && $job->isOpen())
            <form method="POST" action="{{ route('transport.jobs.close', $job) }}" class="card card-body order-first min-w-0 space-y-2 text-sm lg:order-none">@csrf
                <p class="font-semibold">Close the job</p>
                <textarea name="work_done" rows="3" required maxlength="2000" placeholder="Work done and parts replaced" aria-label="Work done" class="form-input">{{ old('work_done') }}</textarea>
                @error('work_done')<p class="form-error">{{ $message }}</p>@enderror
                <div class="grid grid-cols-2 gap-2">
                    <div><label for="closed_on" class="form-label">Done on</label><input id="closed_on" name="closed_on" type="date" required min="{{ $job->opened_on->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('closed_on', today()->toDateString()) }}" class="form-input"></div>
                    <div><label for="cost" class="form-label">Cost (₦)</label><input id="cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost') }}" class="form-input"></div>
                </div>
                @error('closed_on')<p class="form-error">{{ $message }}</p>@enderror
                <input name="payment_ref" maxlength="100" value="{{ old('payment_ref') }}" placeholder="Invoice or payment voucher number" aria-label="Payment reference" class="form-input">
                <label for="odometer" class="form-label">Odometer (km)</label>
                <input id="odometer" name="odometer" type="number" min="0" value="{{ old('odometer', $job->odometer) }}" class="form-input">
                <p class="pt-1 font-medium">Next service</p>
                <div class="grid grid-cols-2 gap-2">
                    <input name="next_service_km" type="number" min="0" value="{{ old('next_service_km', $suggestKm) }}" placeholder="At km" aria-label="Next service at km" class="form-input">
                    <input name="next_service_on" type="date" value="{{ old('next_service_on', $suggestOn) }}" aria-label="Next service by date" class="form-input">
                </div>
                <p class="text-xs text-gray-500">Leave both blank to keep the vehicle's service schedule as it is.</p>
                <button class="btn-primary btn-sm">Close the job</button>
            </form>
        @endif
    </div>
</x-app-layout>
