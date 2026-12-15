<x-app-layout title="Settings">
    <x-slot name="header">Settings</x-slot>

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="mx-auto max-w-4xl space-y-6">
        @csrf
        @method('PUT')

        @foreach($groups as $group => $defs)
            <div class="card">
                <div class="card-header"><h2 class="font-semibold">{{ $group }}</h2></div>
                <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach($defs as $key => $def)
                        @php [$label, $type] = $def; $help = $def[4] ?? null; @endphp
                        @if($type === 'textarea')
                            <div class="sm:col-span-2">
                                <label for="{{ $key }}" class="form-label">{{ $label }}</label>
                                <textarea id="{{ $key }}" name="{{ $key }}" rows="2" class="form-input">{{ old($key, $values[$key]) }}</textarea>
                                @error($key)<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                        @elseif($type === 'select')
                            <x-form.select :name="$key" :label="$label" :options="$def[5]" :value="$values[$key]" :help="$help" required />
                        @else
                            <x-form.input :name="$key" :label="$label" :type="$type === 'int' ? 'number' : 'text'" :value="$values[$key]" :help="$help" :required="in_array('required', $def[2])" />
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Logo, office stamp and ID card signature</h2></div>
            <div class="card-body grid grid-cols-1 gap-6 sm:grid-cols-2">
                <div>
                    <label for="logo" class="form-label">Logo (PNG or JPG, max 2 MB)</label>
                    <img src="{{ route('branding.logo') }}" alt="Current logo" class="my-2 h-20 w-20 rounded border border-gray-200 bg-white object-contain">
                    <input id="logo" name="logo" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                    <p class="form-help">Shown on screens and on PDF letterheads. {{ $hasLogo ? 'Currently an uploaded logo.' : 'Currently the KTIRS logo bundled with the e-Office.' }}</p>
                    @if($hasLogo)<x-form.checkbox name="remove_logo" label="Go back to the bundled KTIRS logo" />@endif
                    @error('logo')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="stamp" class="form-label">Office stamp (transparent PNG preferred)</label>
                    @if($hasStamp)
                        <img src="{{ route('admin.settings.stamp') }}" alt="Current stamp" class="my-2 h-20 w-20 rounded border border-gray-200 bg-white object-contain">
                    @else
                        <p class="my-2 text-sm text-gray-500">No stamp uploaded yet.</p>
                    @endif
                    <input id="stamp" name="stamp" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                    <p class="form-help">Placed on documents at final EC approval (Phase 3). Stored privately.</p>
                    @if($hasStamp)<x-form.checkbox name="remove_stamp" label="Remove the stamp" />@endif
                    @error('stamp')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="id_card_signature" class="form-label">Signature on ID cards (transparent PNG preferred)</label>
                    @if($hasCardSignature)
                        <img src="{{ route('admin.settings.card-signature') }}" alt="Current signature" class="my-2 h-16 w-40 rounded border border-gray-200 bg-white object-contain">
                    @else
                        <p class="my-2 text-sm text-gray-500">No signature uploaded yet. Cards then say “Signature not configured”.</p>
                    @endif
                    <input id="id_card_signature" name="id_card_signature" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                    <p class="form-help">Printed on the back of every staff ID card, above the name set under “ID card design”. Stored privately.</p>
                    @if($hasCardSignature)<x-form.checkbox name="remove_id_card_signature" label="Remove the signature" />@endif
                    @error('id_card_signature')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <button class="btn-primary">Save settings</button>
    </form>
</x-app-layout>
