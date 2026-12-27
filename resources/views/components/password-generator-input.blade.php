@props([
    'name' => 'password',
    'id' => 'password',
    'label' => 'Login Password',
    'required' => false,
    'placeholder' => 'Leave blank to auto-generate & email',
    'hint' => 'If left blank, a secure password will be automatically generated and emailed directly to the user.',
    'showSendEmailCheckbox' => true,
    'checkboxName' => 'send_welcome_email',
    'checkboxLabel' => 'Send Welcome Email with login credentials',
    'showPasswordToggle' => null,
    'value' => '',
])

@php
    $hasPasswordToggle = filter_var(
        $showPasswordToggle ?? in_array($id, ['agent_password', 'agent_edit_password'], true),
        FILTER_VALIDATE_BOOLEAN
    );
@endphp

<div class="password-generator-wrapper">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <label for="{{ $id }}" class="form-label fw-medium mb-0">
            {{ $label }}
            @if($required)
                <span class="text-danger">*</span>
            @else
                <span class="badge bg-light text-muted border ms-1" style="font-size: 0.7rem; font-weight: 500;">Auto-generated if blank</span>
            @endif
        </label>
        <span class="text-muted small" style="font-size: 0.725rem;">
            <i class="bi bi-shield-lock me-1 text-primary"></i>{{ $hasPasswordToggle ? 'Min 6 characters' : 'Hidden for privacy • Min 6 characters' }}
        </span>
    </div>

    <div class="input-group">
        <input type="password"
               id="{{ $id }}"
               name="{{ $name }}"
               value=""
               class="form-control font-monospace @error($name) is-invalid @enderror"
               placeholder="{{ $placeholder }}"
               autocomplete="new-password"
               {{ $required ? 'required' : '' }}>

        @if($hasPasswordToggle)
            <button type="button"
                    class="btn btn-outline-secondary"
                    id="{{ $id }}_toggle_btn"
                    aria-label="Show password"
                    aria-pressed="false"
                    aria-controls="{{ $id }}"
                    title="Show password">
                <i class="bi bi-eye" aria-hidden="true"></i><span class="d-none d-sm-inline" data-toggle-label>Show</span>
            </button>
        @endif

        <button type="button"
                class="btn btn-outline-dark"
                id="{{ $id }}_generate_btn"
                title="{{ $hasPasswordToggle ? 'Generate a secure password' : 'Generate a secure hidden password' }}">
            <i class="bi bi-magic me-1"></i><span class="d-none d-sm-inline">Auto-</span>Generate
        </button>
    </div>

    @error($name)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror

    <!-- Privacy-safe feedback banner when generated (never reveals plaintext) -->
    <div id="{{ $id }}_feedback" class="mt-1 d-none">
        <div class="d-flex align-items-center justify-content-between py-1 px-2 rounded border bg-light small">
            <span class="text-success fw-medium">
                <i class="bi bi-shield-check me-1 text-success"></i> {{ $hasPasswordToggle ? 'Secure password generated' : 'Secure password generated (hidden for privacy)' }}
            </span>
            <span class="text-muted" style="font-size: 0.7rem;">Will be emailed directly</span>
        </div>
    </div>

    @if($hint)
        <div class="form-text text-muted" style="font-size: 0.75rem;">
            {{ $hint }}
        </div>
    @endif

    @if($showSendEmailCheckbox)
        <div class="form-check mt-2">
            <input type="hidden" name="{{ $checkboxName }}" value="0">
            <input class="form-check-input"
                   type="checkbox"
                   name="{{ $checkboxName }}"
                   id="{{ $checkboxName }}"
                   value="1"
                   {{ old($checkboxName, '1') == '1' ? 'checked' : '' }}>
            <label class="form-check-label small fw-medium text-dark" for="{{ $checkboxName }}">
                <i class="bi bi-envelope-check text-primary me-1"></i>
                {{ $checkboxLabel }}
            </label>
        </div>
    @endif
</div>

@push('scripts')
<script>
(function() {
    const input = document.getElementById('{{ $id }}');
    @if($hasPasswordToggle)
    const toggleBtn = document.getElementById('{{ $id }}_toggle_btn');
    @else
    const toggleBtn = null;
    @endif
    const genBtn = document.getElementById('{{ $id }}_generate_btn');
    const feedbackBox = document.getElementById('{{ $id }}_feedback');

    if (!input) return;

    function setPasswordVisibility(visible) {
        input.type = visible ? 'text' : 'password';

        if (!toggleBtn) return;

        toggleBtn.setAttribute('aria-pressed', visible ? 'true' : 'false');
        toggleBtn.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        toggleBtn.setAttribute('title', visible ? 'Hide password' : 'Show password');

        const icon = toggleBtn.querySelector('i');
        if (icon) {
            icon.classList.toggle('bi-eye', !visible);
            icon.classList.toggle('bi-eye-slash', visible);
        }

        const label = toggleBtn.querySelector('[data-toggle-label]');
        if (label) {
            label.textContent = visible ? 'Hide' : 'Show';
        }
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function() {
            setPasswordVisibility(input.type === 'password');
            input.focus();
        });
    }

    function randomIndex(max) {
        if (window.crypto && window.crypto.getRandomValues) {
            const arr = new Uint32Array(1);
            window.crypto.getRandomValues(arr);
            return arr[0] % max;
        }
        return Math.floor(Math.random() * max);
    }

    function generateSecurePassword(length = 12) {
        const uppercase = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const lowercase = 'abcdefghijkmnopqrstuvwxyz';
        const numbers = '23456789';
        const special = '@#$%&*!';

        const getRandom = (str) => str.charAt(randomIndex(str.length));

        let pwd = [
            getRandom(uppercase),
            getRandom(lowercase),
            getRandom(numbers),
            getRandom(special)
        ];

        const allChars = uppercase + lowercase + numbers + special;
        for (let i = pwd.length; i < length; i++) {
            pwd.push(getRandom(allChars));
        }

        for (let i = pwd.length - 1; i > 0; i--) {
            const j = randomIndex(i + 1);
            [pwd[i], pwd[j]] = [pwd[j], pwd[i]];
        }

        return pwd.join('');
    }

    if (genBtn) {
        genBtn.addEventListener('click', function() {
            if (!toggleBtn) {
                setPasswordVisibility(false);
            }
            input.value = generateSecurePassword(12);

            if (feedbackBox) {
                feedbackBox.classList.remove('d-none');
            }
        });
    }
})();
</script>
@endpush
