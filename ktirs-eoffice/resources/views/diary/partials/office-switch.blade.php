{{-- Choose which office's diary (the EC sees every office's). Keeps the other query values. --}}
@if($offices->count() > 1)
    <form method="GET" class="flex items-center gap-2 text-sm">
        @foreach(request()->except('office', 'page') as $k => $v)@if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
        <label for="office-switch" class="text-gray-600">Office</label>
        <select id="office-switch" name="office" class="form-input py-1 text-sm" onchange="this.form.submit()">
            @foreach($offices as $o)<option value="{{ $o->id }}" @selected($o->id === $office->id)>{{ \App\Support\Office::label($o) }}</option>@endforeach
        </select>
        <noscript><button class="btn-secondary btn-sm">Show</button></noscript>
    </form>
@endif
