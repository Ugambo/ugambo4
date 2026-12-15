@php
    $editing = $document->exists;
    $type = old('type', $document->type?->value ?? 'memo');
    $items = old('items', $document->exists ? $document->items->map(fn ($i) => [
        'item_code' => $i->item_code, 'description' => $i->description, 'unit' => $i->unit,
        'quantity' => $i->quantity !== null ? (float) $i->quantity : null,
        'unit_price' => $i->unit_price !== null ? (float) $i->unit_price : null,
    ])->all() : []);
    if (! $items) { $items = [['item_code' => '', 'description' => '', 'unit' => '', 'quantity' => null, 'unit_price' => null]]; }
    $meta = old('meta', $document->meta ?? []);
    $nameMap = collect($allUserOptions)->pluck('name', 'id');
@endphp
@push('head') @vite('resources/js/editor.js') @endpush

<x-app-layout :title="$editing ? 'Edit draft' : 'New'">
    <x-slot name="header">{{ $editing ? 'Edit draft' : 'New document' }}</x-slot>

    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('documents.update', $document) : route('documents.store') }}"
          class="mx-auto max-w-4xl space-y-5"
          x-data="{
              type: @js($type),
              conf: @js((bool) old('is_confidential', $document->is_confidential)),
              get fileNeeded() { return @js($requireFile) && !this.conf && !['leave', 'hr_request'].includes(this.type) },
              items: @js(array_values($items)),
              names: @js($nameMap),
              route: [],
              get hasItems() { return ['voucher', 'store_requisition'].includes(this.type) },
              get hasAmounts() { return this.type === 'voucher' },
              lineAmount(i) { const q = parseFloat(i.quantity || 1), p = parseFloat(i.unit_price); return isNaN(p) ? null : q * p },
              get total() { return this.items.reduce((s, i) => s + (this.lineAmount(i) || 0), 0) },
              money(n) { return n === null ? '' : '₦' + n.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
              addItem() { this.items.push({ item_code: '', description: '', unit: '', quantity: null, unit_price: null }) },
              catalogue: @js((object) $catalogue),
              storeId: @js((string) old('meta.store_id', $meta['store_id'] ?? '')),
              stockItem(i) { return this.catalogue[(i.item_code || '').trim().toUpperCase()] || null },
              fillFromCatalogue(i) { const c = this.stockItem(i); if (c) { i.item_code = c.code; i.description = c.name; i.unit = c.unit } },
              inStock(i) { const c = this.stockItem(i); if (!c || !this.storeId) return ''; const q = c.stock[this.storeId] || 0; return q > 0 ? 'In stock: ' + q.toLocaleString() + ' ' + c.unit : 'Out of stock at this store' },
              refreshRoute() {
                  this.$nextTick(() => {
                      const through = [...this.$root.querySelectorAll('input[name=\'through_ids[]\']')].map(i => this.names[i.value]);
                      const to = this.$root.querySelector('input[name=addressed_to_id]');
                      this.route = [...through, to ? this.names[to.value] : null].filter(Boolean);
                  })
              },
          }"
          x-init="refreshRoute()" @change="if ($event.target.name === 'is_confidential') conf = $event.target.checked">
        @csrf
        @if($editing) @method('PUT') @endif

        {{-- Type --}}
        <div class="card card-body">
            @if(! $editing && $templates->isNotEmpty())
                <div class="mb-4 flex flex-wrap items-end gap-2 border-b border-gray-100 pb-4">
                    <div class="min-w-0 flex-1 sm:max-w-md">
                        <label for="template" class="form-label">Start from a template</label>
                        <select id="template" class="form-input" onchange="if (this.value) window.location = this.value">
                            <option value="">Choose a standard letter or memo…</option>
                            @foreach($templates as $t)<option value="{{ route('documents.create', ['template' => $t->id]) }}" @selected((int) request('template') === $t->id)>{{ $t->name }} ({{ $t->document_type->label() }})</option>@endforeach
                        </select>
                    </div>
                    <a href="{{ route('records.templates.index') }}" class="pb-2 text-sm text-brand-700 hover:underline">All templates</a>
                </div>
                @if(request('template') && str_contains((string) $document->body.(string) $document->subject, '[['))
                    <p class="mb-4 rounded-md bg-gold-50 px-3 py-2 text-sm text-gold-900">Complete the parts in [[double brackets]] before sending.</p>
                @endif
            @endif
            <span class="form-label">What are you writing?</span>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach($types as $t)
                    <label class="cursor-pointer">
                        <input type="radio" name="type" value="{{ $t->value }}" x-model="type" class="peer sr-only">
                        <span class="inline-block rounded-full border border-gray-300 px-3 py-1.5 text-sm peer-checked:border-brand-700 peer-checked:bg-brand-700 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">{{ $t->label() }}</span>
                    </label>
                @endforeach
            </div>
            @error('type')<p class="form-error">{{ $message }}</p>@enderror

            @if(! $editing && $principals->isNotEmpty())
                <div class="mt-4 max-w-md">
                    <label for="author_id" class="form-label">Write as</label>
                    <select id="author_id" name="author_id" class="form-input">
                        <option value="{{ auth()->id() }}">Myself ({{ auth()->user()->name }})</option>
                        @foreach($principals as $p)<option value="{{ $p->id }}" @selected(old('author_id') == $p->id)>On behalf of {{ $p->name }} ({{ $p->designation ?: $p->rank->label() }})</option>@endforeach
                    </select>
                    <p class="form-help">Recorded as "by {{ auth()->user()->name }} on behalf of …". It belongs to their department.</p>
                </div>
            @elseif($editing && $document->composed_by)
                <p class="mt-3 text-sm text-gold-800">Written on behalf of {{ $document->creator->name }}.</p>
            @endif
        </div>

        {{-- Routing --}}
        <div class="card" @click="refreshRoute()" @keyup="refreshRoute()" @picked="refreshRoute()">
            <div class="card-header"><h2 class="font-semibold">Addressing</h2></div>
            <div class="card-body space-y-4">
                <div>
                    <label class="form-label"><span x-text="type === 'outgoing' ? 'To sign it (Director, ED or EC)' : 'To (final addressee)'"></span> <span class="text-red-600">*</span> <span class="font-normal text-gray-500">— needed to send</span></label>
                    <x-picker name="addressed_to_id" :options="$allUserOptions" :selected="old('addressed_to_id', $document->addressed_to_id)" />
                    @error('addressed_to_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="form-label">Through (optional, in order)</label>
                    <x-picker name="through_ids" :options="$allUserOptions" :selected="old('through_ids', $document->through_ids ?? [])" multiple placeholder="Add the people it should pass through first…" />
                    <p class="form-help">It goes to the first "through" person first. Each person can still choose where it goes next.</p>
                    @error('through_ids')<p class="form-error">{{ $message }}</p>@enderror
                    @if($suggested)
                        <p class="mt-2 text-sm">
                            Suggested first recipient: <strong>{{ $suggested->name }}</strong> ({{ $suggested->designation ?: $suggested->rank->label() }})
                            <button type="button" class="ml-1 text-brand-700 underline" @click="$dispatch('picker-set', { name: 'through_ids', id: {{ $suggested->id }} }); refreshRoute()">Send through them</button>
                        </p>
                    @endif
                </div>
                <div x-show="route.length" class="rounded-md bg-gray-50 px-3 py-2 text-sm">
                    <span class="text-gray-500">Route:</span>
                    <span class="font-medium">You</span>
                    <template x-for="(name, i) in route" :key="i"><span> → <span class="font-medium" x-text="name"></span></span></template>
                </div>
                <div>
                    <label class="form-label">Copy (cc)</label>
                    <x-picker name="cc_ids" :options="$allUserOptions" :selected="old('cc_ids', $editing ? $document->ccUsers->pluck('id')->all() : [])" multiple placeholder="People who should see it and may comment…" />
                </div>
                <p class="text-xs text-gray-500">The first person it goes to must be someone you may send to: anyone in your department, any Director, HR, or a more senior rank. The EC and EDs may send to anyone.</p>
            </div>
        </div>

        {{-- Content --}}
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Content</h2></div>
            <div class="card-body space-y-4">
                <div x-show="type === 'leave'" x-cloak class="rounded-md border border-teal-200 bg-teal-50/60 p-3 text-sm text-teal-900">
                    Address it to your Director (through your Head of Unit or Area Revenue Controller if you have one). Once they approve, they forward it to HR, who check your balance, grant it and file it. The signed copy is your leave letter.
                </div>
                <div x-show="type === 'outgoing'" x-cloak class="rounded-md border border-cyan-200 bg-cyan-50/60 p-3 text-sm text-cyan-900">
                    A letter to an outside body. Address it (above) to the officer who will sign it, through anyone who should see it first.
                    Once it is approved and signed, the holder sends it to Registry, who dispatch it and record the proof. The printed letter carries no internal minutes.
                </div>
                <div x-show="type === 'hr_request'" x-cloak class="rounded-md border border-pink-200 bg-pink-50/60 p-3 text-sm text-pink-900">
                    Send it to HR (or through your Director if it needs their approval, e.g. permission to be absent).
                </div>
                <x-form.input name="subject" label="Subject" :value="$document->subject" maxlength="250" x-bind:required="type !== 'leave'"
                              x-bind:placeholder="type === 'leave' ? 'Optional: left blank, it reads Application for … leave' : ''" />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-form.select name="urgency" label="Urgency" :options="$urgencies" :value="$document->urgency" />
                    <div class="flex items-end pb-1">
                        <x-form.checkbox name="is_confidential" label="Confidential" :checked="$document->is_confidential"
                                         help="Only people it passes through (and the EC) can open it. Secretaries/PAs cannot act on it for their principal." />
                    </div>
                </div>

                <div>
                    <label class="form-label">File <span x-show="fileNeeded" class="text-red-600">*</span><span x-show="!fileNeeded" class="font-normal text-gray-500">(optional)</span></label>
                    <x-file-picker name="file_id" :selected="old('file_id') ? \App\Models\OfficeFile::find(old('file_id')) : $document->file" confidential-when="conf" />
                    <p class="form-help" x-show="['leave', 'hr_request'].includes(type)">Leave and HR requests go into your personal file automatically.</p>
                    <p class="form-help" x-show="conf">A confidential document can only go into a confidential file.</p>
                    <p class="form-help" x-show="!conf && !['leave', 'hr_request'].includes(type)">The file it is kept in. Its number is printed on the document and the document goes into the file as soon as it is sent.</p>
                    @error('file_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                {{-- Voucher details --}}
                <div x-show="type === 'voucher'" x-cloak class="grid grid-cols-1 gap-4 rounded-md border border-gold-200 bg-gold-50/50 p-3 sm:grid-cols-2">
                    <x-form.input name="meta[payee_name]" label="Payee" :value="$meta['payee_name'] ?? ''" />
                    @if($budgetLines->isNotEmpty())
                        <div>
                            <label for="meta_budget_line_id" class="form-label">Budget line <span class="text-red-600">*</span></label>
                            <select id="meta_budget_line_id" name="meta[budget_line_id]" class="form-input">
                                <option value="">Choose the line it is charged to…</option>
                                @foreach($budgetLines as $bl)
                                    <option value="{{ $bl['id'] }}" @selected((int) old('meta.budget_line_id', $meta['budget_line_id'] ?? 0) === $bl['id'])>{{ $bl['label'] }} — ₦{{ number_format($bl['available'], 2) }} left</option>
                                @endforeach
                            </select>
                            @error('meta.budget_line_id')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                    @else
                        <x-form.input name="meta[budget_head]" label="Budget head / sub-head" :value="$meta['budget_head'] ?? ''" />
                    @endif
                    <x-form.input name="meta[payee_bank]" label="Payee bank" :value="$meta['payee_bank'] ?? ''" />
                    <x-form.input name="meta[payee_account]" label="Account number" :value="$meta['payee_account'] ?? ''" inputmode="numeric" />
                    @error('meta.payee_name')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror
                </div>

                {{-- Store requisition details --}}
                <div x-show="type === 'store_requisition'" x-cloak class="grid grid-cols-1 gap-4 rounded-md border border-orange-200 bg-orange-50/50 p-3 sm:grid-cols-2">
                    @if($stores)
                        <div>
                            <label for="meta_store_id" class="form-label">Store <span class="text-red-600">*</span></label>
                            <select id="meta_store_id" name="meta[store_id]" x-model="storeId" class="form-input">
                                <option value="">Choose the store…</option>
                                @foreach($stores as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                            @error('meta.store_id')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                    @else
                        <x-form.input name="meta[store]" label="Store" :value="$meta['store'] ?? ''" placeholder="e.g. Main Store, Stationery Store" />
                    @endif
                    <x-form.input name="meta[needed_by]" label="Needed by" type="date" :value="$meta['needed_by'] ?? ''" />
                </div>

                {{-- Outgoing letter: the outside addressee --}}
                <div x-show="type === 'outgoing'" x-cloak class="grid grid-cols-1 gap-4 rounded-md border border-cyan-200 bg-cyan-50/40 p-3 sm:grid-cols-2">
                    <p class="text-sm font-semibold text-cyan-900 sm:col-span-2">Letter addressed to</p>
                    <x-form.input name="meta[recipient_name]" label="Name" :value="$meta['recipient_name'] ?? ''" placeholder="e.g. The Managing Director" />
                    <x-form.input name="meta[recipient_title]" label="Title / designation" :value="$meta['recipient_title'] ?? ''" />
                    <x-form.input name="meta[recipient_organisation]" label="Organisation" :value="$meta['recipient_organisation'] ?? ''" class="sm:col-span-2" />
                    <div class="sm:col-span-2">
                        <label for="meta_recipient_address" class="form-label">Postal address</label>
                        <textarea id="meta_recipient_address" name="meta[recipient_address]" rows="3" maxlength="500" class="form-input">{{ old('meta.recipient_address', $meta['recipient_address'] ?? '') }}</textarea>
                        @error('meta.recipient_address')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <x-form.input name="meta[recipient_email]" label="Email (for dispatch by email)" type="email" :value="$meta['recipient_email'] ?? ''" />
                    <x-form.input name="meta[recipient_cc]" label="Copy by email to (cc, optional)" :value="$meta['recipient_cc'] ?? ''" maxlength="500" placeholder="Other addresses, separated by commas" />
                    <x-form.input name="meta[salutation]" label="Salutation" :value="$meta['salutation'] ?? ''" placeholder="Dear Sir/Madam," />
                    <x-form.input name="meta[their_reference]" label="Their reference (if replying)" :value="$meta['their_reference'] ?? ''" />
                    <x-form.input name="meta[their_date]" label="Date of their letter" type="date" :value="$meta['their_date'] ?? ''" />
                </div>

                {{-- Report period --}}
                <div x-show="type === 'report'" x-cloak class="grid grid-cols-1 gap-4 rounded-md border border-violet-200 bg-violet-50/50 p-3 sm:grid-cols-2">
                    <x-form.input name="meta[period_from]" label="Period from" type="date" :value="$meta['period_from'] ?? ''" />
                    <x-form.input name="meta[period_to]" label="Period to" type="date" :value="$meta['period_to'] ?? ''" />
                </div>

                {{-- Leave application --}}
                <div x-show="type === 'leave'" x-cloak class="rounded-md border border-teal-200 bg-teal-50/40 p-3"
                     x-data="{ lt: @js((string) ($meta['leave_type_id'] ?? '')), balances: @js($leaveBalances) }">
                    @if(! $authorHasHrRecord)
                        <p class="text-sm text-red-700">Your login is not linked to an HR record yet, so you cannot apply for leave. Please contact HR.</p>
                    @endif
                    @error('type')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label for="meta_leave_type_id" class="form-label">Type of leave</label>
                            <select id="meta_leave_type_id" name="meta[leave_type_id]" class="form-input" x-model="lt">
                                <option value="">Choose…</option>
                                @foreach($leaveTypes as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                            </select>
                            <p class="form-help" x-show="lt && balances[lt] !== undefined" x-text="balances[lt] === null ? 'No fixed yearly limit' : balances[lt] + ' day(s) left this year'"></p>
                            @error('meta.leave_type_id')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <x-form.input name="meta[start_date]" label="First day" type="date" :value="$meta['start_date'] ?? ''" />
                        <x-form.input name="meta[end_date]" label="Last day" type="date" :value="$meta['end_date'] ?? ''" />
                        <div class="sm:col-span-3">
                            <label class="form-label">Relief officer (who covers your work)</label>
                            <x-picker name="meta[relief_user_id]" :options="$allUserOptions" :selected="$meta['relief_user_id'] ?? null" placeholder="Optional" />
                            @error('meta.relief_user_id')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <x-form.input name="meta[contact_address]" label="Address while on leave" :value="$meta['contact_address'] ?? ''" class="sm:col-span-2" />
                        <x-form.input name="meta[contact_phone]" label="Phone while on leave" :value="$meta['contact_phone'] ?? ''" />
                    </div>
                    <p class="form-help mt-2">Working-day leave does not count weekends or public holidays. Sick leave needs a medical certificate attached.</p>
                </div>

                {{-- HR request --}}
                <div x-show="type === 'hr_request'" x-cloak class="grid grid-cols-1 gap-4 rounded-md border border-pink-200 bg-pink-50/40 p-3 sm:grid-cols-3">
                    <x-form.select name="meta[request_kind]" label="What is it about?" :options="$hrRequestKinds" :value="$meta['request_kind'] ?? ''" placeholder="Choose…" class="sm:col-span-3" />
                    <x-form.input name="meta[period_from]" label="From (if it covers dates)" type="date" :value="$meta['period_from'] ?? ''" />
                    <x-form.input name="meta[period_to]" label="To" type="date" :value="$meta['period_to'] ?? ''" />
                </div>

                {{-- Line items --}}
                <div x-show="hasItems" x-cloak>
                    <div class="flex items-center justify-between">
                        <span class="form-label" x-text="hasAmounts ? 'Voucher lines' : 'Items requested'"></span>
                        <button type="button" class="btn-secondary btn-sm" @click="addItem()"><x-icon name="plus" class="h-3 w-3" /> Add line</button>
                    </div>
                    @error('items')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="mt-2 space-y-2">
                        <template x-for="(item, i) in items" :key="i">
                            <div class="grid grid-cols-12 gap-2 rounded-md border border-gray-200 p-2">
                                <input x-show="!hasAmounts" :name="`items[${i}][item_code]`" x-model="item.item_code" @change="fillFromCatalogue(item)" list="stock-catalogue" placeholder="Item code" class="form-input col-span-4 mt-0 sm:col-span-2">
                                <input :name="`items[${i}][description]`" x-model="item.description" placeholder="Description" class="form-input mt-0" :class="hasAmounts ? 'col-span-12 sm:col-span-5' : 'col-span-8 sm:col-span-5'">
                                <input x-show="!hasAmounts" :name="`items[${i}][unit]`" x-model="item.unit" placeholder="Unit (e.g. ream)" class="form-input col-span-4 mt-0 sm:col-span-2">
                                <input :name="`items[${i}][quantity]`" x-model="item.quantity" type="number" step="0.01" min="0" placeholder="Qty" class="form-input col-span-4 mt-0 sm:col-span-2">
                                <template x-if="hasAmounts">
                                    <input :name="`items[${i}][unit_price]`" x-model="item.unit_price" type="number" step="0.01" min="0" placeholder="Unit price (₦)" class="form-input col-span-5 mt-0 sm:col-span-3">
                                </template>
                                <div class="col-span-3 flex items-center justify-end gap-2 sm:col-span-1" :class="hasAmounts ? 'sm:col-span-2' : ''">
                                    <span x-show="hasAmounts" class="text-xs font-medium text-gray-700" x-text="money(lineAmount(item))"></span>
                                    <button type="button" class="text-gray-400 hover:text-red-600" @click="items.splice(i, 1); if (!items.length) addItem()" aria-label="Remove line">&times;</button>
                                </div>
                                <p x-show="!hasAmounts && inStock(item)" x-text="inStock(item)" class="col-span-12 -mt-1 text-xs" :class="inStock(item).startsWith('Out') ? 'text-red-700' : 'text-gray-500'"></p>
                            </div>
                        </template>
                    </div>
                    @if($catalogue)
                        <datalist id="stock-catalogue">
                            @foreach($catalogue as $c)<option value="{{ $c['code'] }}">{{ $c['name'] }} ({{ $c['unit'] }})</option>@endforeach
                        </datalist>
                        <p x-show="!hasAmounts" class="mt-1 text-xs text-gray-500">Type an item code or pick one from the store catalogue to fill in the name and unit.</p>
                    @endif
                    <p x-show="hasAmounts" class="mt-2 text-right text-sm">Total: <strong x-text="money(total)"></strong></p>
                </div>

                <div>
                    <label for="body" class="form-label" x-text="hasItems ? 'Details / justification (optional)' : (type === 'leave' ? 'Reason / remarks (optional)' : 'Text')"></label>
                    <input id="body" type="hidden" name="body" value="{{ old('body', $document->body) }}">
                    <trix-editor input="body" class="trix-content form-input min-h-[12rem] bg-white"></trix-editor>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                <x-form.input name="related_reference" label="Refers to an earlier document (optional)" :value="old('related_reference', $document->related?->reference)" placeholder="Reference, e.g. KTIRS/PITD/MEMO/2026/0004" />
            </div>
        </div>

        {{-- Attachments --}}
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Attachments</h2></div>
            <div class="card-body space-y-3">
                @if($editing && $document->attachments->isNotEmpty())
                    <ul class="space-y-1 text-sm">
                        @foreach($document->attachments as $a)
                            <li>📎 <a href="{{ route('attachments.show', $a) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a> <span class="text-gray-500">({{ $a->humanSize() }})</span></li>
                        @endforeach
                    </ul>
                @endif
                <input type="file" name="attachments[]" multiple accept="{{ collect($attachmentExtensions)->map(fn ($e) => '.'.$e)->join(',') }}" class="block w-full text-sm">
                <p class="form-help">Allowed: {{ implode(', ', $attachmentExtensions) }} · up to {{ $maxUploadMb }} MB each · max {{ \App\Support\Attachments::MAX_FILES }} at a time.</p>
                @error('attachments')<p class="form-error">{{ $message }}</p>@enderror
                @foreach($errors->get('attachments.*') as $messages)@foreach($messages as $m)<p class="form-error">{{ $m }}</p>@endforeach @endforeach
            </div>
        </div>

        <div class="card card-body">
            <label for="cover_minute" class="form-label">Covering minute (optional)</label>
            <textarea id="cover_minute" name="cover_minute" rows="2" class="form-input" placeholder="e.g. Forwarded for your kind consideration and approval, please.">{{ old('cover_minute') }}</textarea>
        </div>

        @php $me = auth()->user(); @endphp
        <div class="card card-body" x-data="{ sign: @js((bool) old('sign')) }" id="sign-section">
            @if($me->hasSignature())
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="sign" value="1" x-model="sign" class="mt-0.5 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                    <span><span class="font-medium">Sign it as the author</span>
                        <span class="block text-xs text-gray-500">Your signature goes on the PDF and the content is locked: you will not be able to recall it. Only when writing in your own name.</span></span>
                </label>
                <div x-show="sign" x-cloak class="mt-3">
                    <label class="form-label" for="signing_secret">{{ $me->hasSigningPin() ? 'Signing PIN (or your password)' : 'Your password' }}</label>
                    <input id="signing_secret" name="signing_secret" type="password" class="form-input max-w-xs" autocomplete="off" :required="sign" @if($me->hasSigningPin()) inputmode="numeric" @endif>
                </div>
            @else
                <p class="text-sm text-gray-600">To sign documents you write, <a href="{{ route('profile.edit') }}#signature" class="text-brand-700 underline">add your signature</a> on your profile. Sending unsigned is fine: approvers sign when they approve.</p>
            @endif
            @error('sign')<p class="form-error">{{ $message }}</p>@enderror
            @error('signing_secret')<p class="form-error">{{ $message }}</p>@enderror
        </div>

        <div class="sticky bottom-0 z-20 -mx-4 flex flex-wrap items-center gap-2 border-t border-gray-200 bg-white/95 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0">
            <button name="intent" value="send" class="btn-primary"><x-icon name="send" class="h-4 w-4" /> Send</button>
            <button name="intent" value="draft" class="btn-secondary">Save draft</button>
            @if($editing && ! $document->reference)
                <button type="submit" form="delete-draft" class="ml-auto text-sm text-red-700 hover:underline" onclick="return confirm('Delete this draft?')">Delete draft</button>
            @endif
        </div>
    </form>

    @if($editing && ! $document->reference)
        <form id="delete-draft" method="POST" action="{{ route('documents.destroy', $document) }}">@csrf @method('DELETE')</form>
    @endif
</x-app-layout>
