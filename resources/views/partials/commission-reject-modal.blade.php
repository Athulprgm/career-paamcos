@once
<div class="modal fade" id="commissionRejectModal" tabindex="-1" aria-labelledby="commissionRejectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="commissionRejectModalForm" method="POST" action="">
            @csrf
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="commissionRejectModalLabel">
                        <i class="bi bi-x-circle me-2"></i>Reject Commission <span id="commissionRejectModalNumber" class="font-monospace"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="commissionRejectModalMeta" class="alert alert-light border small mb-3 d-none"></div>
                    <div class="mb-0">
                        <label for="commissionRejectReasonInput" class="form-label fw-bold">
                            Rejection Reason <span class="text-danger">*</span>
                        </label>
                        <textarea name="rejection_reason"
                                  id="commissionRejectReasonInput"
                                  class="form-control"
                                  rows="3"
                                  required
                                  maxlength="1000"
                                  placeholder="Explain why this commission is being rejected..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="bi bi-x-circle me-1"></i> Reject Commission
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@pushOnce('scripts')
<script>
(function() {
    function populateCommissionRejectModal(trigger) {
        if (!trigger) {
            return;
        }
        const form = document.getElementById('commissionRejectModalForm');
        const numSpan = document.getElementById('commissionRejectModalNumber');
        const metaBox = document.getElementById('commissionRejectModalMeta');
        const reasonInput = document.getElementById('commissionRejectReasonInput');

        const url = trigger.getAttribute('data-reject-url') || '';
        const number = trigger.getAttribute('data-commission-number') || '';
        const amount = trigger.getAttribute('data-commission-amount') || '';
        const agent = trigger.getAttribute('data-commission-agent') || '';

        if (form) {
            form.setAttribute('action', url);
        }
        if (numSpan) {
            numSpan.textContent = number ? ('(' + number + ')') : '';
        }
        if (metaBox) {
            const parts = [];
            if (agent) {
                parts.push('Agent: ' + agent);
            }
            if (amount) {
                parts.push('Amount: ₹' + amount);
            }
            if (parts.length > 0) {
                metaBox.textContent = parts.join(' • ');
                metaBox.classList.remove('d-none');
            } else {
                metaBox.textContent = '';
                metaBox.classList.add('d-none');
            }
        }
        if (reasonInput) {
            reasonInput.value = '';
        }
    }

    document.addEventListener('click', function(event) {
        const trigger = event.target.closest('[data-commission-reject-trigger]');
        if (trigger) {
            populateCommissionRejectModal(trigger);
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        const modalEl = document.getElementById('commissionRejectModal');
        if (!modalEl) {
            return;
        }
        modalEl.addEventListener('show.bs.modal', function(event) {
            populateCommissionRejectModal(event.relatedTarget);
        });
    });
})();
</script>
@endPushOnce
@endonce
