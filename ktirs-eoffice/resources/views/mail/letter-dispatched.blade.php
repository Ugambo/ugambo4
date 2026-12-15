<x-mail::message>
@if($dispatch->addressee_name)
Dear {{ $dispatch->addressee_name }},
@else
Dear Sir/Madam,
@endif

Please find attached our letter **{{ $dispatch->reference }}**{{ $dispatch->letter_date ? ' dated '.$dispatch->letter_date->format('j F Y') : '' }} on the subject:

**{{ $dispatch->subject }}**

The letter is signed electronically. Its authenticity can be confirmed with the verification code or QR code printed at the foot of each page.

@if($enclosures)
Enclosed with it:

@foreach($enclosures as $name)
- {{ $name }}
@endforeach
@endif

@if($leftOut)
These enclosures were too large to send by email and will be sent separately: {{ implode(', ', $leftOut) }}.
@endif

@if($orgEmail)
For any enquiry, please reply to this email or write to {{ $orgEmail }}, quoting our reference.
@endif

{{ $org }}
</x-mail::message>
