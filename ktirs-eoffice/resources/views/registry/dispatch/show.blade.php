@php
    use App\Enums\DispatchStatus;
    $signed = $dispatch->attachments->where('category', 'signed_copy');
    $proofs = $dispatch->attachments->where('category', 'proof');
    $canOpenLetter = $dispatch->document && auth()->user()->can('view', $dispatch->document);
@endphp
<x-app-layout :title="$dispatch->dispatch_number">
    <x-slot name="header">Dispatch {{ $dispatch->dispatch_number }}</x-slot>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $dispatch->status->badgeClasses() }}">{{ $dispatch->status->label() }}</span>
        @if($dispatch->emailed_by_system)<span class="badge bg-sky-100 text-sky-800">Emailed by the e-Office</span>@endif
        <a href="{{ route('dispatch.index') }}" class="ml-auto text-sm text-brand-700 hover:underline">← Dispatch register</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        <div class="space-y-6 lg:col-span-3">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Letter</h2></div>
                <dl class="grid grid-cols-[8rem_1fr] gap-x-3 gap-y-2 p-4 text-sm sm:px-6">
                    <dt class="text-gray-500">Reference</dt>
                    <dd class="font-mono font-semibold">
                        @if($canOpenLetter)<a href="{{ route('documents.show', $dispatch->document) }}" class="text-brand-700 hover:underline">{{ $dispatch->reference }}</a>@else{{ $dispatch->reference }}@endif
                        @unless($dispatch->document_id)<span class="ml-1 font-sans text-xs font-normal text-gray-500">(produced outside the e-Office)</span>@endunless
                    </dd>
                    <dt class="text-gray-500">Date</dt><dd>{{ $dispatch->letter_date?->format('j F Y') ?? '—' }}</dd>
                    <dt class="text-gray-500">Subject</dt><dd class="font-medium">{{ $dispatch->subject }}</dd>
                    <dt class="text-gray-500">Addressee</dt>
                    <dd>{{ $dispatch->addresseeLine() }}
                        @if($dispatch->addressee_address)<span class="block whitespace-pre-line text-gray-600">{{ $dispatch->addressee_address }}</span>@endif
                        @if($dispatch->addressee_email)<span class="block text-xs text-gray-500">{{ $dispatch->addressee_email }}</span>@endif
                    </dd>
                    <dt class="text-gray-500">From</dt><dd>{{ $dispatch->directorate?->name ?? 'Office of the EC' }}@if($dispatch->requester) · sent by {{ $dispatch->requester->name }}@endif</dd>
                    @if($dispatch->notes)<dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $dispatch->notes }}</dd>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Progress</h2></div>
                <ol class="space-y-3 p-4 text-sm sm:px-6">
                    <li class="flex gap-3"><span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-gold-500"></span>
                        <div>Entered in the register {{ $dispatch->created_at->format('j M Y, H:i') }} by {{ $dispatch->creator->name }}</div></li>
                    @if($dispatch->dispatched_at)
                        <li class="flex gap-3"><span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-sky-500"></span>
                            <div>Dispatched {{ $dispatch->dispatched_at->format('j M Y, H:i') }} · {{ $dispatch->method?->label() }}
                                @if($dispatch->courier_name) · {{ $dispatch->courier_name }}@endif @if($dispatch->tracking_number) · tracking {{ $dispatch->tracking_number }}@endif
                                @if($dispatch->emailed_by_system) · emailed to {{ $dispatch->addressee_email }} from the e-Office @endif
                                <span class="block text-xs text-gray-500">by {{ $dispatch->dispatcher?->name }}</span></div></li>
                    @endif
                    @if($dispatch->delivered_at)
                        <li class="flex gap-3"><span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $dispatch->status === DispatchStatus::Delivered ? 'bg-brand-600' : 'bg-red-500' }}"></span>
                            <div>{{ $dispatch->status === DispatchStatus::Delivered ? 'Delivered' : 'Returned undelivered' }} {{ $dispatch->delivered_at->format('j M Y') }}@if($dispatch->received_by_name) · received by {{ $dispatch->received_by_name }}@endif</div></li>
                    @endif
                </ol>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Files</h2></div>
                <div class="divide-y divide-gray-100">
                    @foreach(['Signed copy' => $signed, 'Proof of dispatch / delivery' => $proofs] as $heading => $files)
                        <div class="p-4 sm:px-6">
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $heading }}</p>
                            @forelse($files as $a)
                                <p class="flex flex-wrap items-center gap-2 text-sm">
                                    <a href="{{ route('dispatch.files.show', [$dispatch, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a>
                                    <span class="text-xs text-gray-500">{{ $a->humanSize() }} · {{ $a->created_at->format('j M Y') }}</span>
                                    @if($a->isImage() || $a->mime === 'application/pdf')<a href="{{ route('dispatch.files.show', [$dispatch, $a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="text-xs text-gray-600 underline">view</a>@endif
                                </p>
                            @empty
                                <p class="text-sm {{ $heading === 'Signed copy' || $dispatch->status === DispatchStatus::Pending || $dispatch->emailed_by_system ? 'text-gray-500' : 'font-medium text-gold-800' }}">{{ $dispatch->emailed_by_system && $heading !== 'Signed copy' ? 'Sent by the e-Office: the email log is the proof.' : 'None yet.' }}</p>
                            @endforelse
                        </div>
                    @endforeach
                </div>
            </section>

            @if($dispatch->emails->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Emails sent from the e-Office</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($dispatch->emails as $mail)
                            <li class="px-4 py-3 sm:px-6">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="badge {{ $mail->badgeClasses() }}">{{ $mail->statusLabel() }}</span>
                                    <span class="font-medium">{{ $mail->to_email }}</span>
                                    @if($mail->cc)<span class="text-gray-500">cc {{ implode(', ', $mail->cc) }}</span>@endif
                                    <span class="ml-auto text-xs text-gray-500">{{ $mail->kind === 'resend' ? 'Sent again' : 'First email' }} by {{ $mail->sender?->name }} · {{ ($mail->sent_at ?? $mail->created_at)->format('j M Y, g:i a') }}</span>
                                </div>
                                <p class="mt-1 text-xs text-gray-600">Attached: {{ implode(', ', $mail->files['attached'] ?? []) ?: '—' }}{{ ! empty($mail->files['left_out']) ? ' · Too large, not attached: '.implode(', ', $mail->files['left_out']) : '' }}</p>
                                @if($mail->error)<p class="mt-1 text-xs text-red-700">{{ $mail->error }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        @if($canUpdate)
            <div class="space-y-6 lg:col-span-2">
                @if($dispatch->status === DispatchStatus::Pending)
                    <form method="POST" action="{{ route('dispatch.dispatched', $dispatch) }}" enctype="multipart/form-data" class="card"
                          x-data="{ method: @jsv(old('method', $dispatch->addressee_email && ! $dispatch->addressee_address ? 'email' : 'hand')), emailNow: @jsv((bool) old('email_now', $hasSignedPdf)) }">
                        @csrf
                        <div class="card-header"><h2 class="font-semibold">Record the dispatch</h2></div>
                        <div class="card-body space-y-3">
                            <div>
                                <label for="method" class="form-label">Method <span class="text-red-600">*</span></label>
                                <select id="method" name="method" class="form-input" x-model="method">
                                    @foreach($methods as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                </select>
                                @error('method')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <x-form.input name="dispatched_at" label="Date and time" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required />
                            <div x-show="method === 'courier' || method === 'post'" x-cloak class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div x-show="method === 'courier'"><x-form.input name="courier_name" label="Courier company" /></div>
                                <x-form.input name="tracking_number" label="Waybill / tracking / registered post no." />
                            </div>
                            <div x-show="method === 'email'" x-cloak class="space-y-2">
                                <x-form.input name="addressee_email" label="Email address" type="email" :value="$dispatch->addressee_email" />
                                <div>
                                    <label for="cc_emails" class="form-label">Copy to (cc)</label>
                                    <input id="cc_emails" name="cc_emails" value="{{ old('cc_emails', implode(', ', $dispatch->cc_emails ?? [])) }}" maxlength="500" class="form-input" placeholder="Other addresses, separated by commas">
                                    @error('cc_emails')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                                @if($hasSignedPdf)
                                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="email_now" value="1" x-model="emailNow" :disabled="method !== 'email'" class="mt-0.5 rounded border-gray-300">
                                        <span>Send the signed PDF from the e-Office now <span class="block text-xs text-gray-500">The email is the proof. Replies go to the address in Settings.</span></span></label>
                                    @if($enclosures->isNotEmpty())
                                        <label x-show="emailNow" class="flex items-start gap-2 text-sm"><input type="checkbox" name="with_enclosures" value="1" @checked(old('with_enclosures', true)) class="mt-0.5 rounded border-gray-300">
                                            <span>Attach the enclosures too <span class="block text-xs text-gray-500">{{ $enclosures->pluck('original_name')->join(', ') }}</span></span></label>
                                    @endif
                                @else
                                    <p class="text-xs text-gray-500">No signed PDF on record: send it from the office mailbox and upload the sent email as proof.</p>
                                @endif
                                @error('email_now')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <div x-show="!(method === 'email' && emailNow)">
                                <label for="proofs" class="form-label">Proof (dispatch book page, courier receipt, sent email…)</label>
                                <input id="proofs" name="proofs[]" type="file" multiple accept="application/pdf,image/jpeg,image/png" class="mt-1 block w-full text-sm">
                                <p class="form-help">Optional now; needed before delivery can be confirmed.</p>
                                @foreach($errors->get('proofs.*') as $m)<p class="form-error">{{ $m[0] }}</p>@endforeach
                            </div>
                            <div>
                                <label for="notes" class="form-label">Notes (optional)</label>
                                <textarea id="notes" name="notes" rows="2" maxlength="1000" class="form-input">{{ old('notes') }}</textarea>
                            </div>
                            <button class="btn-primary w-full sm:w-auto" x-text="method === 'email' && emailNow ? 'Send by email and record' : 'Record dispatch'">Record dispatch</button>
                        </div>
                    </form>
                @elseif($dispatch->status === DispatchStatus::Dispatched)
                    <form method="POST" action="{{ route('dispatch.confirm', $dispatch) }}" enctype="multipart/form-data" class="card" x-data="{ outcome: @jsv(old('outcome', 'delivered')) }">
                        @csrf
                        <div class="card-header"><h2 class="font-semibold">Confirm delivery</h2></div>
                        <div class="card-body space-y-3">
                            <div class="flex gap-4 text-sm">
                                <label class="flex items-center gap-2"><input type="radio" name="outcome" value="delivered" x-model="outcome"> Delivered</label>
                                <label class="flex items-center gap-2"><input type="radio" name="outcome" value="returned" x-model="outcome"> Returned undelivered</label>
                            </div>
                            <x-form.input name="delivered_at" label="Date" type="date" :value="now()->toDateString()" :max="now()->toDateString()" required />
                            <div x-show="outcome === 'delivered'"><x-form.input name="received_by_name" label="Received / signed for by" /></div>
                            <div>
                                <label for="c-proofs" class="form-label">Proof of delivery <span x-show="outcome === 'delivered' && {{ $proofs->isEmpty() && ! $dispatch->emailed_by_system ? 'true' : 'false' }}" class="text-red-600">*</span></label>
                                <input id="c-proofs" name="proofs[]" type="file" multiple accept="application/pdf,image/jpeg,image/png" class="mt-1 block w-full text-sm">
                                <p class="form-help">Acknowledged copy, courier proof of delivery, or the reply email.</p>
                                @error('proofs')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="c-notes" class="form-label"><span x-text="outcome === 'returned' ? 'Why it came back' : 'Notes (optional)'"></span></label>
                                <textarea id="c-notes" name="notes" rows="2" maxlength="1000" class="form-input">{{ old('notes') }}</textarea>
                                @error('notes')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <button class="btn-primary">Save</button>
                        </div>
                    </form>
                @endif

                @if($dispatch->dispatched_at && $hasSignedPdf)
                    <details class="card" @if($errors->has('to_email')) open @endif>
                        <summary class="cursor-pointer select-none px-4 py-3 text-sm font-semibold">Email the letter {{ $dispatch->emailed_by_system ? 'again' : 'from the e-Office' }}</summary>
                        <form method="POST" action="{{ route('dispatch.resend', $dispatch) }}" class="space-y-3 border-t border-gray-100 p-4">
                            @csrf
                            <x-form.input name="to_email" label="To" type="email" :value="$dispatch->addressee_email" required />
                            <div>
                                <label for="r-cc" class="form-label">Copy to (cc)</label>
                                <input id="r-cc" name="cc_emails" value="{{ old('cc_emails', implode(', ', $dispatch->cc_emails ?? [])) }}" maxlength="500" class="form-input" placeholder="Separated by commas">
                                @error('cc_emails')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            @if($enclosures->isNotEmpty())
                                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="with_enclosures" value="1" checked class="mt-0.5 rounded border-gray-300"> <span>Attach the enclosures too</span></label>
                            @endif
                            <p class="text-xs text-gray-500">For a wrong address, or when the addressee asks for it again. Each email is logged on this page.</p>
                            <button class="btn-secondary">Send</button>
                        </form>
                    </details>
                @endif

                <form method="POST" action="{{ route('dispatch.files.store', $dispatch) }}" enctype="multipart/form-data" class="card">
                    @csrf
                    <div class="card-header"><h2 class="font-semibold">Add files</h2></div>
                    <div class="card-body space-y-3">
                        <x-form.select name="category" label="Kind" :options="\App\Models\Dispatch::CATEGORIES" value="proof" required />
                        <input name="files[]" type="file" multiple accept="application/pdf,image/jpeg,image/png" class="block w-full text-sm" required>
                        @error('files')<p class="form-error">{{ $message }}</p>@enderror
                        @foreach($errors->get('files.*') as $m)<p class="form-error">{{ $m[0] }}</p>@endforeach
                        <button class="btn-secondary">Upload</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
