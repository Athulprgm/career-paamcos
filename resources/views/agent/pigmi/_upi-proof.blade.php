@php
    $proofPrefix = $prefix ?? 'upi';
    $hasStaticQr = ! empty($qrConfig['qr_image_url']);
    $hasDynamicQr = ! empty($qrConfig['qr_svg']) || ! empty($qrConfig['qr_svg_data_uri']);
    $qrEnabled = (bool) ($qrConfig['qr_enabled'] ?? false);
    $todayIstDate = ($nowIst ?? \Carbon\Carbon::now('Asia/Kolkata'))->toDateString();
    $utrId = $proofPrefix.'UtrInput';
    $screenshotId = $proofPrefix.'ScreenshotInput';
    $previewWrapId = $proofPrefix.'ScreenshotPreviewWrap';
    $previewImgId = $proofPrefix.'ScreenshotPreviewImg';
    $previewNameId = $proofPrefix.'ScreenshotName';
    $qrBoxId = $proofPrefix.'QrDisplayBox';
    $qrModeStaticId = $proofPrefix.'QrModeStatic';
    $qrModeDynamicId = $proofPrefix.'QrModeDynamic';
    $qrAmountLabelId = $proofPrefix.'QrAmountLabel';
    $qrHintId = $proofPrefix.'QrHint';
@endphp

<div class="upi-proof-section" data-prefix="{{ $proofPrefix }}">
    @if(! $qrEnabled)
        <div class="alert alert-warning small mb-3">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            Bank UPI QR payments are currently disabled by Super Admin. Please switch to Cash if enabled.
        </div>
    @else
        <!-- Bank QR Card (Static vs Prefilled Dynamic toggle) -->
        <div class="p-3 rounded-3 border bg-light text-center mb-3" id="{{ $proofPrefix }}BankQrCard">
            <div class="fw-bold small mb-1">{{ ($qrConfig['bank_name'] ?? '') ?: 'Bank UPI QR' }}</div>
            <div class="fs-4 fw-bold text-success num-tabular mb-2" id="{{ $qrAmountLabelId }}">
                @if(! empty($initialAmount) && (float) $initialAmount > 0)
                    ₹{{ number_format((float) $initialAmount, 2) }}
                @endif
            </div>

            @if($hasStaticQr)
                <div class="btn-group btn-group-sm mb-3" role="group">
                    <button type="button" class="btn btn-outline-dark" id="{{ $qrModeStaticId }}">Static QR</button>
                    <button type="button" class="btn btn-dark" id="{{ $qrModeDynamicId }}">Amount Prefilled</button>
                </div>
            @endif

            <div id="{{ $qrBoxId }}" class="mb-2">
                @if($hasDynamicQr && ! empty($qrConfig['qr_svg_data_uri']))
                    <img src="{{ $qrConfig['qr_svg_data_uri'] }}" alt="Amount Prefilled UPI QR" class="img-fluid rounded border bg-white p-2" style="max-height: 200px; max-width: 200px;">
                @elseif($hasStaticQr)
                    <img src="{{ $qrConfig['qr_image_url'] }}" alt="Bank UPI QR" class="img-fluid rounded border bg-white p-2" style="max-height: 200px; max-width: 200px;">
                @else
                    <div class="py-4 text-muted small">
                        <i class="bi bi-qr-code fs-1 d-block mb-1"></i>
                        Bank UPI QR is not configured yet in Head Office settings.
                    </div>
                @endif
            </div>

            <div class="small text-muted mb-2" id="{{ $qrHintId }}">
                @if($hasDynamicQr)
                    Ask the customer to scan — the amount fills in automatically.
                @elseif($hasStaticQr)
                    Ask the customer to scan and enter the exact amount.
                @endif
            </div>

            @if(! empty($qrConfig['upi_id']))
                <div class="d-inline-flex align-items-center gap-2 bg-white border rounded-pill px-3 py-1 small">
                    <span class="text-muted">UPI ID:</span>
                    <span class="font-monospace fw-semibold text-dark">{{ $qrConfig['upi_id'] }}</span>
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none copy-upi-btn" data-upi="{{ $qrConfig['upi_id'] }}" title="Copy UPI ID">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>
            @endif
        </div>
    @endif

    <!-- Payment Screenshot / Camera Proof -->
    <div class="p-3 rounded-3 border bg-white mb-3">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span class="badge bg-dark text-white rounded-3 p-2"><i class="bi bi-camera-fill"></i></span>
            <div>
                <div class="fw-bold small">Payment Proof Photo (Optional)</div>
                <div class="text-muted" style="font-size: 0.78rem;">Capture with camera or upload screenshot (JPG, PNG, WEBP up to 5 MB).</div>
            </div>
        </div>

        <input type="file"
               name="screenshot"
               id="{{ $screenshotId }}"
               accept="image/jpeg,image/png,image/webp"
               capture="environment"
               class="form-control form-control-sm">

        <div id="{{ $previewWrapId }}" class="mt-2 p-2 border rounded-3 bg-light d-none">
            <div class="d-flex align-items-center gap-3">
                <img id="{{ $previewImgId }}" src="" alt="Payment Proof Preview" class="rounded border bg-white object-fit-cover" style="width: 64px; height: 64px;">
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-semibold small">Payment Evidence Attached</div>
                    <div class="text-muted small text-truncate" id="{{ $previewNameId }}"></div>
                </div>
                <button type="button" class="btn btn-outline-danger btn-sm" id="{{ $proofPrefix }}RemoveScreenshotBtn">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- 12-Digit Optional UTR + IST Date & Time -->
    <div class="mb-3">
        <label class="form-label fw-semibold small" for="{{ $utrId }}">12-Digit UPI Reference / UTR (Optional)</label>
        <input type="text"
               name="utr_number"
               id="{{ $utrId }}"
               value="{{ old('utr_number') }}"
               maxlength="12"
               inputmode="numeric"
               pattern="\d{12}"
               class="form-control font-monospace"
               placeholder="Enter 12-digit UTR or leave blank">
        <div class="form-text small" id="{{ $proofPrefix }}UtrHint">
            Optional. If entered, must be exactly 12 digits (0–9).
        </div>
    </div>

    <div class="row g-2 mb-2">
        <div class="col-6">
            <label class="form-label fw-semibold small">Txn Date (IST)</label>
            <input type="date"
                   name="transaction_date"
                   value="{{ old('transaction_date') }}"
                   max="{{ $todayIstDate }}"
                   class="form-control form-control-sm">
        </div>
        <div class="col-6">
            <label class="form-label fw-semibold small">Txn Time (IST)</label>
            <input type="time"
                   name="transaction_time"
                   value="{{ old('transaction_time') }}"
                   class="form-control form-control-sm">
        </div>
    </div>

    <div class="small text-muted mb-1">
        <i class="bi bi-info-circle me-1"></i>UPI payments remain <strong>Pending</strong> until an administrator verifies actual bank credit.
    </div>
</div>
