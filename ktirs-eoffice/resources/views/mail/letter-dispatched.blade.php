<x-mail::message>
@if($dispatch->addressee_name)
Dear {{ $dispatch->addressee_name }},
@else
Dear Sir/Madam,
@endif

Please find attached our letter **{{ $dispatch->reference }}**@if($dispatch->letter_date) dated {{ $dispatch->letter_date->format('j F Y') }}@endif on the subject:

**{{ $dispatch->subject }}**

The letter is signed electronically. Its authenticity can be confirmed with the verification code or QR code printed at the foot of each page.

@if($orgEmail)
For any enquiry, please reply to this email or write to {{ $orgEmail }}, quoting our reference.
@endif

{{ $org }}
</x-mail::message>
