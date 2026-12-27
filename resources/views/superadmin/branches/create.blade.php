@extends('superadmin.layouts.app')

@section('page-title', 'Add Branch')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Add Branch</h1>
        <div class="page-breadcrumb">Branch &amp; Structure / <a href="{{ route('superadmin.branches.index') }}" style="color:inherit;">Branches</a> / New</div>
    </div>
    <a href="{{ route('superadmin.branches.index') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>
</div>

<div class="row">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Branch Information</div>
            <div class="card-body p-4">
                <form method="POST" action="{{ route('superadmin.branches.store') }}">
                    @csrf

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="name" class="form-label">Branch Name <span class="text-danger">*</span></label>
                            <input type="text" id="name" name="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name') }}" placeholder="e.g. Main Central Branch" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-4">
                            <label for="code" class="form-label">Branch Code <span class="text-danger">*</span></label>
                            <input type="text" id="code" name="code"
                                   class="form-control @error('code') is-invalid @enderror"
                                   value="{{ old('code') }}" placeholder="BR001" required maxlength="30"
                                   pattern="[A-Za-z0-9_-]+" title="Use letters, numbers, hyphens, or underscores only (no slashes).">
                            <div class="form-text" style="font-size:0.75rem;">Letters, numbers, hyphens, or underscores only (no <code>/</code> or <code>\</code>).</div>
                            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label for="address" class="form-label">Address</label>
                            <textarea id="address" name="address" rows="2"
                                      class="form-control @error('address') is-invalid @enderror"
                                      placeholder="Full branch address">{{ old('address') }}</textarea>
                            @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6">
                            <label for="phone" class="form-label">Phone</label>
                            <input type="text" id="phone" name="phone"
                                   class="form-control @error('phone') is-invalid @enderror"
                                   value="{{ old('phone') }}" placeholder="+91 9876543210">
                            @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" name="email"
                                   class="form-control @error('email') is-invalid @enderror"
                                   value="{{ old('email') }}" placeholder="branch@example.com">
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text" style="font-size:0.75rem;">Used for login and branch notifications.</div>
                        </div>

                        <div class="col-12">
                            <x-password-generator-input
                                name="password"
                                id="branch_password"
                                label="Temporary Login Password"
                                placeholder="Leave blank to auto-generate & email"
                                hint="For temporary or initial login via Branch Code or Email. Auto-generated if left blank."
                                checkboxLabel="Send Welcome Email with credentials to branch email"
                            />
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" id="is_active"
                                       name="is_active" value="1"
                                       {{ old('is_active', '1') == '1' ? 'checked' : '' }}>
                                <label class="form-check-label" for="is_active">Active</label>
                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-dark">
                            <i class="bi bi-check-lg me-1"></i> Create Branch
                        </button>
                        <a href="{{ route('superadmin.branches.index') }}" class="btn btn-outline-dark">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Live Branch Login Portal Preview Panel -->
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-link-45deg me-1"></i> Dedicated Login Portal</span>
                <span class="badge bg-success-subtle text-success">Live Link Preview</span>
            </div>
            <div class="card-body p-4">
                <p class="text-muted small mb-3">
                    Every branch automatically gets a dedicated login portal with branch branding, branch name, and isolated authentication.
                </p>

                <div class="p-3 mb-3 rounded-3 border" style="background: var(--surface-subtle, #f8fafc);">
                    <div class="text-xs text-muted mb-1 text-uppercase fw-semibold">Branch Name</div>
                    <div class="fw-bold fs-15 mb-2.5 text-truncate" id="previewBranchName" style="color: var(--text-heading, #0f172a);">Main Central Branch</div>

                    <div class="text-xs text-muted mb-1 text-uppercase fw-semibold">Branch Portal URL</div>
                    <div class="input-group input-group-sm">
                        <input type="text" readonly class="form-control font-monospace" id="previewLoginUrl" value="{{ url('/branch/BR001/login') }}">
                        <button type="button" class="btn btn-outline-dark" id="btnCopyPreviewUrl">
                            <i class="bi bi-clipboard"></i> Copy
                        </button>
                    </div>
                </div>

                <div class="small text-muted d-flex align-items-start gap-2">
                    <i class="bi bi-info-circle text-muted mt-0.5 shrink-0"></i>
                    <div>
                        Once created, this link will be presented in a popup modal, shown on the branches table, and dispatched in the welcome email to the branch admin.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const nameInput = document.getElementById('name');
    const codeInput = document.getElementById('code');
    const previewName = document.getElementById('previewBranchName');
    const previewUrl = document.getElementById('previewLoginUrl');
    const btnCopy = document.getElementById('btnCopyPreviewUrl');
    const baseUrl = "{{ url('/branch') }}";

    function updatePreview() {
        const nameVal = nameInput ? nameInput.value.trim() : '';
        const codeVal = codeInput ? codeInput.value.trim().toUpperCase() : '';

        if (previewName) {
            previewName.textContent = nameVal || 'Branch Name Preview';
        }

        const safeCode = codeVal ? encodeURIComponent(codeVal) : 'BR001';
        if (previewUrl) {
            previewUrl.value = `${baseUrl}/${safeCode}/login`;
        }
    }

    if (nameInput) nameInput.addEventListener('input', updatePreview);
    if (codeInput) codeInput.addEventListener('input', updatePreview);

    if (btnCopy && previewUrl) {
        btnCopy.addEventListener('click', async function () {
            const originalHtml = btnCopy.innerHTML;
            let copied = false;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(previewUrl.value);
                    copied = true;
                }
            } catch (e) {
                copied = false;
            }
            if (!copied) {
                try {
                    const ta = document.createElement('textarea');
                    ta.value = previewUrl.value;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    copied = document.execCommand('copy');
                    document.body.removeChild(ta);
                } catch (e) {
                    copied = false;
                }
            }
            if (copied) {
                btnCopy.innerHTML = '<i class="bi bi-check2 text-success"></i> Copied!';
                setTimeout(() => { btnCopy.innerHTML = originalHtml; }, 2000);
            } else if (typeof window.showToast === 'function') {
                window.showToast('Failed to copy link. Please copy it manually.', 'error');
            } else {
                btnCopy.innerHTML = '<i class="bi bi-x-circle text-danger"></i> Failed';
                setTimeout(() => { btnCopy.innerHTML = originalHtml; }, 2000);
            }
        });
    }

    updatePreview();
});
</script>
@endpush

@endsection
