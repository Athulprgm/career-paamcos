@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Bank QR Management')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Bank QR Management (Direct UPI)</h1>
        <div class="page-breadcrumb">Pigmi Collection / Common Society Bank QR Code &amp; UPI ID Configuration</div>
    </div>
    <span class="badge {{ $qrConfig['qr_enabled'] ? 'bg-success' : 'bg-danger' }} fs-6 px-3 py-2">
        {{ $qrConfig['qr_enabled'] ? 'UPI QR Payments Enabled' : 'UPI QR Payments Disabled' }}
    </span>
</div>

@include('admin.pigmi._nav')

<div class="row g-4">
    <div class="col-lg-7">
        <form method="POST" action="{{ route('admin.pigmi.bank-qr.update') }}" enctype="multipart/form-data" class="card">
            @csrf
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Configure Common Bank QR &amp; UPI Details</h6>
            </div>
            <div class="card-body">
                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="qr_enabled" value="0">
                    <input class="form-check-input" type="checkbox" name="qr_enabled" id="qrEnabledSwitch" value="1" {{ $qrConfig['qr_enabled'] ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="qrEnabledSwitch">Enable Direct Bank UPI QR Payments for All Collection Agents</label>
                </div>

                <div class="form-check form-switch mb-4">
                    <input type="hidden" name="auto_verify_upi" value="0">
                    <input class="form-check-input" type="checkbox" name="auto_verify_upi" id="autoVerifyUpiSwitch" value="1" {{ !empty($qrConfig['auto_verify_upi']) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="autoVerifyUpiSwitch">Auto-Verify UPI Collections at Submission (Instant Receipt)</label>
                    <div class="form-text">Disable this if you want UPI collections to wait in the Admin Payment Verification queue before crediting the ledger.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Bank Name <span class="text-danger">*</span></label>
                    <input type="text" name="bank_name" value="{{ old('bank_name', $qrConfig['bank_name']) }}" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Payee / Society Account Name <span class="text-danger">*</span></label>
                    <input type="text" name="payee_name" id="payeeNameInput" value="{{ old('payee_name', $qrConfig['payee_name']) }}" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Society UPI ID (VPA)</label>
                    <input type="text" name="upi_id" id="upiIdInput" value="{{ old('upi_id', $qrConfig['upi_id']) }}" class="form-control font-monospace" placeholder="e.g. multicred@sbi">
                    <div class="form-text">Used both to display to customers and to generate amount-prefilled dynamic UPI QR codes in Flutter.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Upload Default Bank Static QR Image (JPG, PNG, WebP, max 5MB)</label>
                    <input type="file" name="qr_image" id="qrImageInput" accept="image/jpeg,image/png,image/webp" class="form-control">
                    <input type="hidden" name="qr_raw_payload" id="qrRawPayloadInput" value="{{ old('qr_raw_payload', $qrConfig['qr_raw_payload'] ?? '') }}">
                    <div id="qrDecodeStatus" class="form-text">Shared by all collection agents. Uploading a UPI QR image will automatically extract its UPI details.</div>
                </div>

                @if($qrConfig['qr_image_url'])
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" name="remove_qr_image" id="removeQrImage" value="1">
                    <label class="form-check-label text-danger small" for="removeQrImage">Remove currently uploaded static QR image</label>
                </div>
                @endif
            </div>
            <div class="card-footer bg-white d-flex justify-content-end">
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Save Bank QR Configuration</button>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Uploaded Static Bank QR Preview</h6>
            </div>
            <div class="card-body text-center">
                @if($qrConfig['qr_image_url'])
                    <img src="{{ $qrConfig['qr_image_url'] }}" alt="Uploaded Bank QR" class="img-fluid border rounded p-2 bg-white mb-3" style="max-height: 240px;">
                    <div class="fw-bold">{{ $qrConfig['bank_name'] }}</div>
                    <div class="small text-muted font-monospace">{{ $qrConfig['upi_id'] ?: 'No UPI ID set' }}</div>
                @else
                    <div class="p-4 border rounded bg-light text-muted">
                        <i class="bi bi-qr-code fs-1 d-block mb-2"></i>
                        No static Bank QR image uploaded yet.
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Amount-Prefilled UPI QR Preview</h6>
                <span class="badge bg-light text-dark border">Optional Dynamic</span>
            </div>
            <div class="card-body text-center">
                @if($qrConfig['qr_svg'] || $qrConfig['upi_id'])
                    <div class="input-group input-group-sm mb-3" style="max-width: 240px; margin: 0 auto;">
                        <span class="input-group-text">₹</span>
                        <input type="number" step="0.01" min="1" id="dynamicPreviewAmt" value="{{ $previewAmount }}" class="form-control">
                        <button type="button" id="refreshDynamicQrBtn" class="btn btn-dark">Preview</button>
                    </div>
                    <div id="dynamicQrContainer" class="d-inline-block border rounded p-2 bg-white mb-2">
                        {!! $qrConfig['qr_svg'] !!}
                    </div>
                    <div class="small text-muted font-monospace text-break" id="dynamicQrUri">{{ $qrConfig['prefilled_upi_uri'] }}</div>
                @else
                    <div class="small text-muted">Configure a valid UPI ID on the left to preview amount-prefilled UPI QR codes.</div>
                @endif
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
<script>
document.getElementById('qrImageInput')?.addEventListener('change', function(event) {
    const file = event.target.files?.[0];
    const statusEl = document.getElementById('qrDecodeStatus');
    const payloadInput = document.getElementById('qrRawPayloadInput');
    if (!file || typeof jsQR !== 'function') return;

    const reader = new FileReader();
    reader.onload = function(e) {
        const img = new Image();
        img.onload = function() {
            const canvas = document.createElement('canvas');
            canvas.width = img.width;
            canvas.height = img.height;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0);
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const decoded = jsQR(imageData.data, imageData.width, imageData.height);

            if (decoded && decoded.data) {
                payloadInput.value = decoded.data;
                if (decoded.data.toLowerCase().startsWith('upi://pay')) {
                    try {
                        const url = new URL(decoded.data);
                        const pa = url.searchParams.get('pa') || '';
                        const pn = url.searchParams.get('pn') || '';
                        const upiInput = document.getElementById('upiIdInput');
                        const payeeInput = document.getElementById('payeeNameInput');
                        if (pa && upiInput && !upiInput.value.trim()) {
                            upiInput.value = pa;
                        }
                        if (pn && payeeInput && !payeeInput.value.trim()) {
                            payeeInput.value = pn;
                        }
                        if (statusEl) {
                            statusEl.innerHTML = `<span class="text-success fw-semibold">QR decoded!</span> Extracted UPI ID: <code>${pa || 'N/A'}</code>`;
                        }
                    } catch (_) {}
                } else if (statusEl) {
                    statusEl.innerHTML = '<span class="text-success fw-semibold">QR payload decoded and saved.</span>';
                }
            } else if (statusEl) {
                statusEl.innerHTML = '<span class="text-warning">Could not auto-decode QR from image. Please verify the UPI ID manually.</span>';
            }
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
});

document.getElementById('refreshDynamicQrBtn')?.addEventListener('click', async function() {
    const amt = document.getElementById('dynamicPreviewAmt').value || 500;
    const res = await fetch(`{{ route('admin.pigmi.bank-qr.preview') }}?amount=${encodeURIComponent(amt)}`);
    if (!res.ok) return;
    const data = await res.json();
    if (data.qr_svg) {
        document.getElementById('dynamicQrContainer').innerHTML = data.qr_svg;
    }
    if (data.upi_uri) {
        document.getElementById('dynamicQrUri').textContent = data.upi_uri;
    }
});
</script>
@endsection
