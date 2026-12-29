@php
    $appName = config('app.name', 'Pristine Agro');
@endphp
Hello {{ $agent->name }},

Use the link below to access your {{ $appName }} Agent Portal:
{{ $loginLink }}

Download the Agent Mobile App (APK / Google Play):
{{ route('app.download') }}

Account Summary:
- Agent ID: {{ $agent->member_code ?? $agent->agent_id }}
- Registered Email: {{ $agent->email }}
- Designation: {{ $agent->rank?->name ?? 'Associate' }} (Free Field)
- Valid Until: {{ $expiresAt ? $expiresAt->format('d M Y, h:i A') : 'Valid for 7 days' }}

Security Guidelines:
This sign-in link is exclusive to your account. Never share or forward this message.

--
{{ $appName }}
