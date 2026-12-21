@if(auth()->user()?->isSuperAdmin())
<div class="modal fade" id="superAdminResetAgentPasswordModal" tabindex="-1" aria-labelledby="superAdminResetAgentPasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="superAdminResetAgentPasswordForm" method="POST" action="" class="modal-content border shadow-sm">
            @csrf
            <div class="modal-header bg-light py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-dark text-white" style="width:30px;height:30px;font-size:0.85rem;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <div>
                        <h6 class="modal-title fw-bold text-dark mb-0" id="superAdminResetAgentPasswordModalLabel">Set / Reset Agent Password</h6>
                        <div class="text-muted small" id="resetModalAgentSubtitle" style="font-size:0.75rem;">—</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-info small py-2 px-3 mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    Setting or resetting a password immediately updates the agent's login credentials and stores an AES-256 encrypted copy viewable by Super Admin.
                </div>

                <div class="mb-3">
                    <label for="resetModalPasswordInput" class="form-label fw-semibold small">New Password</label>
                    <div class="input-group">
                        <input type="text"
                               id="resetModalPasswordInput"
                               name="password"
                               class="form-control font-monospace"
                               placeholder="Leave blank to auto-generate (10 chars)"
                               autocomplete="new-password"
                               minlength="6"
                               maxlength="64">
                        <button type="button" class="btn btn-outline-secondary" id="resetModalToggleBtn" title="Hide / Show password">
                            <i class="bi bi-eye-slash" id="resetModalToggleIcon"></i>
                        </button>
                        <button type="button" class="btn btn-outline-dark" id="resetModalGenerateBtn">
                            <i class="bi bi-magic me-1"></i>Auto-Generate
                        </button>
                    </div>
                    <div class="form-text small">Minimum 6 characters. Leave blank to auto-generate a strong password.</div>
                </div>

                <div class="form-check">
                    <input type="hidden" name="send_welcome_email" value="0">
                    <input class="form-check-input" type="checkbox" name="send_welcome_email" id="resetModalSendEmail" value="1">
                    <label class="form-check-label small fw-medium" for="resetModalSendEmail">
                        Send updated login credentials email to <span id="resetModalAgentEmail" class="fw-semibold">—</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-dark">
                    <i class="bi bi-check-lg me-1"></i> Save New Password
                </button>
            </div>
        </form>
    </div>
</div>

@pushOnce('scripts')
<script>
(function() {
    window.openResetAgentPasswordModal = function(btn) {
        const form = document.getElementById('superAdminResetAgentPasswordForm');
        const subtitle = document.getElementById('resetModalAgentSubtitle');
        const emailLabel = document.getElementById('resetModalAgentEmail');
        const emailCheckbox = document.getElementById('resetModalSendEmail');
        const input = document.getElementById('resetModalPasswordInput');

        if (!form || !btn) return;

        const name = btn.dataset.agentName || 'Agent';
        const code = btn.dataset.agentCode || '';
        const email = btn.dataset.agentEmail || '';
        const resetUrl = btn.dataset.resetUrl || '';

        form.action = resetUrl;
        if (subtitle) subtitle.textContent = code ? (name + ' (' + code + ')') : name;
        if (emailLabel) emailLabel.textContent = email || 'No email configured';
        if (emailCheckbox) {
            emailCheckbox.checked = false;
            emailCheckbox.disabled = !email;
        }
        if (input) {
            input.value = '';
            input.type = 'text';
        }

        const modalEl = document.getElementById('superAdminResetAgentPasswordModal');
        if (modalEl) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    const toggleBtn = document.getElementById('resetModalToggleBtn');
    const toggleIcon = document.getElementById('resetModalToggleIcon');
    const pwdInput = document.getElementById('resetModalPasswordInput');
    const genBtn = document.getElementById('resetModalGenerateBtn');

    if (toggleBtn && pwdInput) {
        toggleBtn.addEventListener('click', function() {
            const show = pwdInput.type === 'password';
            pwdInput.type = show ? 'text' : 'password';
            if (toggleIcon) {
                toggleIcon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    }

    if (genBtn && pwdInput) {
        genBtn.addEventListener('click', function() {
            const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
            const lower = 'abcdefghijkmnopqrstuvwxyz';
            const nums = '23456789';
            const spec = '@#$%&*!';
            const randIdx = function(max) {
                if (window.crypto && window.crypto.getRandomValues) {
                    const arr = new Uint32Array(1);
                    window.crypto.getRandomValues(arr);
                    return arr[0] % max;
                }
                return Math.floor(Math.random() * max);
            };
            const pick = (s) => s.charAt(randIdx(s.length));
            const all = upper + lower + nums + spec;
            let chars = [pick(upper), pick(lower), pick(nums), pick(spec)];
            for (let i = chars.length; i < 10; i++) {
                chars.push(pick(all));
            }
            for (let i = chars.length - 1; i > 0; i--) {
                const j = randIdx(i + 1);
                [chars[i], chars[j]] = [chars[j], chars[i]];
            }
            pwdInput.type = 'text';
            if (toggleIcon) toggleIcon.className = 'bi bi-eye-slash';
            pwdInput.value = chars.join('');
        });
    }
})();
</script>
@endPushOnce
@endif
