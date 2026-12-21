@php
    $appName = config('app.name', 'Pristine Agro');
@endphp
Hello {{ $recipientName }},

We received a request to reset the password for your {{ $accountType }} account ({{ $loginEmail }}) on {{ $appName }}.

Reset Password Link (valid for {{ $expireMinutes }} minutes):
{{ $resetUrl }}

Security Guidelines:
1. This password reset link is single-use and expires in {{ $expireMinutes }} minutes.
2. If you did not request a password reset, no action is needed.
3. Never share your password or reset link with anyone.

--
{{ $appName }}
