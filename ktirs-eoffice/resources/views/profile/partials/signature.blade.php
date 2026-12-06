<div class="card" id="signature">
    <div class="card-header"><h2 class="font-semibold">Signature and signing PIN</h2></div>
    <div class="card-body space-y-6">
        <div class="flex flex-wrap items-center gap-4">
            <div class="flex h-24 w-64 items-center justify-center rounded-md border border-dashed border-gray-300 bg-[repeating-conic-gradient(#f3f4f6_0_25%,#fff_0_50%)] bg-[length:16px_16px]">
                @if($user->hasSignature())
                    <img src="{{ route('profile.signature.show') }}?v={{ $user->signature_updated_at?->timestamp }}" alt="Your signature" class="max-h-20 max-w-[15rem] object-contain">
                @else
                    <span class="text-sm text-gray-500">No signature yet</span>
                @endif
            </div>
            <div class="text-sm text-gray-600">
                @if($user->hasSignature())
                    Added {{ $user->signature_updated_at?->format('j M Y') }}. Replacing it does not change documents you already signed.
                @else
                    Your signature is placed on documents when you approve or sign them. It is stored privately.
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <form method="POST" action="{{ route('profile.signature.update') }}" x-data="signaturePad" @submit="submit($event)" class="space-y-2">
                @csrf
                <p class="form-label">Draw it</p>
                <canvas x-ref="canvas" class="h-40 w-full touch-none rounded-md border border-gray-300 bg-white" aria-label="Signature pad"></canvas>
                <input type="hidden" name="signature_data" x-ref="data">
                <div class="flex gap-2">
                    <button class="btn-primary btn-sm">Save drawn signature</button>
                    <button type="button" class="btn-secondary btn-sm" @click="clear()">Clear</button>
                </div>
                @error('signature_data')<p class="form-error">{{ $message }}</p>@enderror
            </form>

            <form method="POST" action="{{ route('profile.signature.update') }}" enctype="multipart/form-data" class="space-y-2">
                @csrf
                <label class="form-label" for="signature_file">Or upload an image</label>
                <input id="signature_file" type="file" name="signature_file" accept=".png,.jpg,.jpeg" class="block w-full text-sm" required>
                <p class="form-help">Sign in dark ink on plain white paper and take a clear photo, or use a PNG with a transparent background. The white background is removed automatically.</p>
                <button class="btn-secondary btn-sm">Upload signature</button>
                @error('signature_file')<p class="form-error">{{ $message }}</p>@enderror
            </form>
        </div>

        <form method="POST" action="{{ route('profile.pin.update') }}" class="max-w-xl space-y-3 border-t border-gray-100 pt-5">
            @csrf @method('PUT')
            <div>
                <h3 class="font-semibold">Signing PIN</h3>
                <p class="text-sm text-gray-600">
                    @if($user->hasSigningPin()) Your PIN was set on {{ $user->pin_set_at?->format('j M Y') }}. You can change it below.
                    @else Set a 6-digit PIN to sign quickly. Without one, you confirm each signature with your password.
                    @endif
                </p>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="form-label" for="pin_current_password">Current password</label>
                    <input id="pin_current_password" type="password" name="current_password" class="form-input" required autocomplete="current-password">
                </div>
                <div>
                    <label class="form-label" for="pin">New PIN</label>
                    <input id="pin" type="password" name="pin" class="form-input" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off">
                </div>
                <div>
                    <label class="form-label" for="pin_confirmation">Repeat PIN</label>
                    <input id="pin_confirmation" type="password" name="pin_confirmation" class="form-input" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off">
                </div>
            </div>
            @foreach(['current_password', 'pin'] as $f)@error($f)<p class="form-error">{{ $message }}</p>@enderror @endforeach
            <button class="btn-primary btn-sm">{{ $user->hasSigningPin() ? 'Change PIN' : 'Set PIN' }}</button>
        </form>
    </div>
</div>
