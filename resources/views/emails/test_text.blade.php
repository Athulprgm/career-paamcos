@php
    $appName = config('app.name', 'Pristine Agro');
@endphp
Mail Delivery System Verified — {{ $appName }}

This automated message confirms that outbound SMTP mail delivery for {{ $appName }} is configured and operational.

@if(!empty($note))
Notice: {{ $note }}

@endif
Configuration Summary:
- Host: {{ config('mail.mailers.smtp.host') }}
- Port: {{ config('mail.mailers.smtp.port', 587) }}
- Sender: {{ config('mail.from.address') }}
- Dispatched At: {{ now()->format('d M Y H:i:s T') }}

--
{{ $appName }}
