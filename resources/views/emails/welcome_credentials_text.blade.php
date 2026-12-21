@php
    $appName = config('app.name', 'Pristine Agro');
@endphp
Welcome, {{ $recipientName }}

Your {{ $accountType }} account with {{ $appName }} has been provisioned.

@if(!empty($customMessage))
Notice: {{ $customMessage }}

@endif
Account Details:
- Login Email: {{ $loginEmail }}
- Temporary Password: {{ $rawPassword }}
- Role / Designation: {{ $accountType }}@if(!empty($roleOrRank)) ({{ $roleOrRank }})@endif

- Assigned Branch: {{ $branchName ?: 'Central Administration' }}
@if(!empty($identifier))
- Reference ID: {{ $identifier }}
@endif

Sign in to Portal:
{{ $magicLoginUrl ?: $loginUrl }}

Security Guidelines:
1. Sign in using the temporary credentials above and update your password in Profile Settings immediately.
2. Never share your login details, temporary password, or OTP with anyone.

--
{{ $appName }}
