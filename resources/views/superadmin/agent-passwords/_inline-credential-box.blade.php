@if(auth()->user()?->isSuperAdmin() && ! $agent->isSuperAdmin())
@php
    $hasStoredPassword = $agent->hasViewablePassword();
    $allowInlineReset = $showResetButton ?? true;
    $boxId = 'agent-pwd-box-'.$agent->id;
@endphp
<div class="mt-2 pt-2 border-top" id="{{ $boxId }}">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="text-muted small fw-semibold text-uppercase" style="font-size:0.7rem;">
                <i class="bi bi-shield-lock text-success me-1"></i>Agent Password (Super Admin):
            </span>
            @if($hasStoredPassword)
                <code class="px-2 py-1 rounded border bg-white text-dark font-monospace user-select-all"
                      id="{{ $boxId }}-display"
                      data-revealed="0"
                      style="font-size:0.85rem; letter-spacing:0.06em;">••••••••••••</code>
            @else
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:0.75rem;">
                    <i class="bi bi-clock-history me-1"></i>Not captured yet (captures on next login)
                </span>
            @endif
        </div>

        <div class="d-flex align-items-center gap-1 flex-wrap">
            @if($hasStoredPassword)
                <button type="button"
                        class="btn btn-sm btn-outline-dark d-inline-flex align-items-center gap-1"
                        id="{{ $boxId }}-toggle"
                        data-reveal-url="{{ route('superadmin.agent-passwords.reveal', $agent) }}"
                        onclick="toggleInlineAgentPassword('{{ $boxId }}', this)">
                    <i class="bi bi-eye" id="{{ $boxId }}-toggle-icon"></i>
                    <span id="{{ $boxId }}-toggle-text">Show</span>
                </button>
                <button type="button"
                        class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                        id="{{ $boxId }}-copy"
                        data-reveal-url="{{ route('superadmin.agent-passwords.reveal', $agent) }}"
                        onclick="copyInlineAgentPassword('{{ $boxId }}', this)">
                    <i class="bi bi-clipboard" id="{{ $boxId }}-copy-icon"></i>
                    <span id="{{ $boxId }}-copy-text">Copy</span>
                </button>
            @endif
            @if($allowInlineReset)
            <button type="button"
                    class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                    data-agent-name="{{ $agent->name }}"
                    data-agent-code="{{ $agent->member_code ?? $agent->agent_id }}"
                    data-agent-email="{{ $agent->email }}"
                    data-reset-url="{{ route('superadmin.agent-passwords.reset', $agent) }}"
                    onclick="openResetAgentPasswordModal(this)">
                <i class="bi bi-arrow-repeat"></i>
                <span>{{ $hasStoredPassword ? 'Reset Password' : 'Set Password' }}</span>
            </button>
            @endif
        </div>
    </div>
</div>

@if($allowInlineReset)
@include('superadmin.agent-passwords._reset-modal')
@endif

@pushOnce('scripts')
<script>
(function() {
    const cache = {};

    async function fetchAgentPassword(boxId, url) {
        if (Object.prototype.hasOwnProperty.call(cache, boxId)) {
            return cache[boxId];
        }

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({})
        });

        if (!res.ok) {
            throw new Error('Request failed');
        }

        const data = await res.json();
        if (data && data.has_password && typeof data.password === 'string') {
            cache[boxId] = data.password;
            return data.password;
        }

        return null;
    }

    window.toggleInlineAgentPassword = async function(boxId, btn) {
        const display = document.getElementById(boxId + '-display');
        const icon = document.getElementById(boxId + '-toggle-icon');
        const text = document.getElementById(boxId + '-toggle-text');
        if (!display || !btn) return;

        if (display.dataset.revealed === '1') {
            display.textContent = '••••••••••••';
            display.dataset.revealed = '0';
            if (icon) icon.className = 'bi bi-eye';
            if (text) text.textContent = 'Show';
            return;
        }

        btn.disabled = true;
        try {
            const pwd = await fetchAgentPassword(boxId, btn.dataset.revealUrl);
            if (pwd !== null) {
                display.textContent = pwd;
                display.dataset.revealed = '1';
                if (icon) icon.className = 'bi bi-eye-slash';
                if (text) text.textContent = 'Hide';
            } else {
                display.textContent = 'Not available';
            }
        } catch (e) {
            if (window.Toast && typeof window.Toast.error === 'function') {
                window.Toast.error('Unable to retrieve agent password.');
            }
        } finally {
            btn.disabled = false;
        }
    };

    window.copyInlineAgentPassword = async function(boxId, btn) {
        const icon = document.getElementById(boxId + '-copy-icon');
        const text = document.getElementById(boxId + '-copy-text');
        if (!btn) return;

        btn.disabled = true;
        try {
            const pwd = await fetchAgentPassword(boxId, btn.dataset.revealUrl);
            if (pwd === null) return;

            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(pwd);
            } else {
                const ta = document.createElement('textarea');
                ta.value = pwd;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }

            if (icon) icon.className = 'bi bi-check-lg text-success';
            if (text) text.textContent = 'Copied!';
            setTimeout(function() {
                if (icon) icon.className = 'bi bi-clipboard';
                if (text) text.textContent = 'Copy';
            }, 2000);
        } catch (e) {
            if (window.Toast && typeof window.Toast.error === 'function') {
                window.Toast.error('Unable to copy password.');
            }
        } finally {
            btn.disabled = false;
        }
    };
})();
</script>
@endPushOnce
@endif
