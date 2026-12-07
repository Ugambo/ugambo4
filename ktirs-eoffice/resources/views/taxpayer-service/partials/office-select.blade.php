{{-- Where the work is recorded: the desk at headquarters (empty value) or an office. Needs $offices, $atHq; optional $current. --}}
@php $current = old('revenue_centre_id', $current ?? ($atHq ? '' : $offices->first()?->id)); @endphp
<label for="revenue_centre_id" class="form-label">{{ $label ?? 'Office' }}</label>
<select id="revenue_centre_id" name="revenue_centre_id" class="form-input">
    @if($atHq)<option value="" @selected((string) $current === '')>Taxpayer Service (HQ)</option>@endif
    @foreach($offices as $o)<option value="{{ $o->id }}" @selected((string) $current === (string) $o->id)>{{ $o->name }}</option>@endforeach
</select>
@error('revenue_centre_id')<p class="form-error">{{ $message }}</p>@enderror
