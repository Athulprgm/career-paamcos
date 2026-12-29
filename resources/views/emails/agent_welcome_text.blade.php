@php
    $appName = config('app.name', 'Pristine Agro');
    $cleanId = trim(preg_replace('/\s+/', ' ', (string) ($identifier ?? '')));
    $formattedId = $cleanId !== ''
        ? (str_contains($cleanId, ' ') ? $cleanId : trim(chunk_split($cleanId, 4, ' ')))
        : '—';
@endphp
Welcome, {{ $recipientName }}

Your Free Field Agent Account ({{ $formattedId }}) with {{ $appName }} has been provisioned.

@if(!empty($customMessage))
Notice: {{ $customMessage }}

@endif
Account Details:
- Agent ID: {{ $formattedId }}
- Designation: {{ strtoupper($roleOrRank ?: 'Associate') }}
- Operating Mode: FREE FIELD
- Login Email: {{ $loginEmail }}
- Password: {{ $rawPassword }}

Sign in to Agent Portal:
{{ $loginUrl }}

Download the Agent Mobile App (APK / Google Play):
{{ route('app.download') }}

Security Guidelines:
Please update your temporary password in Profile Settings after signing in and never share your credentials or OTP with anyone.

--
{{ $appName }}
Central Administration Support
