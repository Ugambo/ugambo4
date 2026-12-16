{{-- Likelihood and impact selects. $prefix '' or 'residual_'; $l and $i the current values; $optional allows "not rated". --}}
@php $optional ??= false; $p = $prefix ?? ''; @endphp
<div><label for="{{ $p }}likelihood" class="form-label">{{ $p ? 'Residual likelihood' : 'Likelihood' }}</label>
    <select id="{{ $p }}likelihood" name="{{ $p }}likelihood" @required(! $optional) class="form-input">
        @if($optional)<option value="">Not rated</option>@endif
        @foreach(\App\Models\AuditRisk::LIKELIHOOD as $v => $lbl)<option value="{{ $v }}" @selected((string) old($p.'likelihood', $l) === (string) $v)>{{ $v }} · {{ $lbl }}</option>@endforeach
    </select>@error($p.'likelihood')<p class="form-error">{{ $message }}</p>@enderror</div>
<div><label for="{{ $p }}impact" class="form-label">{{ $p ? 'Residual impact' : 'Impact' }}</label>
    <select id="{{ $p }}impact" name="{{ $p }}impact" @required(! $optional) class="form-input">
        @if($optional)<option value="">Not rated</option>@endif
        @foreach(\App\Models\AuditRisk::IMPACT as $v => $lbl)<option value="{{ $v }}" @selected((string) old($p.'impact', $i) === (string) $v)>{{ $v }} · {{ $lbl }}</option>@endforeach
    </select>@error($p.'impact')<p class="form-error">{{ $message }}</p>@enderror</div>
