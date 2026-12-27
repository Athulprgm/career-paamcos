@extends('superadmin.layouts.app')

@php
    $isEdit = $pigmiCustomerAccount !== null;
    $cust = $pigmiCustomerAccount?->customer;
    $kyc = $cust?->kyc;
    $autoAssignAllowed = (bool) ($usage['auto_assign_registered_customers'] ?? true);
@endphp

@section('page-title', $isEdit ? 'Edit Pigmi Customer' : 'Add Pigmi Customer')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">{{ $isEdit ? 'Update Customer' : 'Add a Customer' }}</h1>
        <div class="page-breadcrumb">
            Pigmi Collection / {{ $isEdit ? $pigmiCustomerAccount->pigmi_account_number.' — '.$cust?->name : 'Set up a daily savings account' }}
        </div>
    </div>
    <a href="{{ $isEdit ? route('agent.pigmi.customers.show', $pigmiCustomerAccount) : route('agent.pigmi.customers.index') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>
</div>

@include('agent.pigmi._nav')

<div class="card border-0 shadow-sm mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0E6330, #0A4D24); color: #fff; border-radius: 20px;">
    <div class="card-body p-4 d-flex align-items-center gap-3">
        <div class="rounded-4 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px; background: #C8F44D; color: #10201A;">
            <i class="bi {{ $isEdit ? 'bi-person-gear' : 'bi-person-plus-fill' }} fs-4"></i>
        </div>
        <div>
            <h5 class="fw-bold mb-1">{{ $isEdit ? 'Editing Saver Profile' : 'Welcome a New Saver' }}</h5>
            <div class="small" style="color: rgba(255,255,255,0.78);">
                @if($isEdit)
                    Changes take effect immediately on their Pigmi savings account.
                @elseif($autoAssignAllowed)
                    This customer will be auto-assigned to you — collect their very first deposit right after saving.
                @else
                    This customer will be queued for Super Admin assignment after registration.
                @endif
            </div>
        </div>
    </div>
</div>

<form method="POST" action="{{ $isEdit ? route('agent.pigmi.customers.update', $pigmiCustomerAccount) : route('agent.pigmi.customers.store') }}">
    @csrf
    @if($isEdit)
        @method('PUT')
        <input type="hidden" name="redirect_to" value="show">
    @endif

    <div class="row g-4">
        <div class="col-lg-6">
            <!-- Section 1: Personal Details -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-person me-2 text-success"></i>Who is saving?</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Full Name *</label>
                        <input type="text" name="name" value="{{ old('name', $cust?->name) }}" class="form-control" required placeholder="e.g. Ramesh Kulkarni">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Mobile Number *</label>
                        <input type="text" name="mobile" value="{{ old('mobile', $cust?->mobile) }}" class="form-control" required placeholder="10-digit mobile number">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Email for Receipts (Optional)</label>
                        <input type="email" name="email" value="{{ old('email', $cust?->email) }}" class="form-control" placeholder="customer@example.com">
                    </div>
                    <div class="mb-0">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold small mb-0">Date of Birth (Optional)</label>
                            <span class="badge bg-success-subtle text-success border border-success-subtle d-none" id="dobAgeBadge"></span>
                        </div>
                        <input type="date" name="date_of_birth" id="dobInput" value="{{ old('date_of_birth', $cust?->date_of_birth?->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control">
                    </div>
                </div>
            </div>

            <!-- Section 2: Optional KYC -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-person-vcard me-2 text-success"></i>Identity Verification (Optional KYC)</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">ID Card Type</label>
                        <select name="id_type" id="kycIdType" class="form-select">
                            @foreach($idTypes as $code => $label)
                                <option value="{{ $code }}" {{ old('id_type', $kyc?->id_type ?? 'AADHAAR') === $code ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold small" id="kycIdLabel">ID Card Number (Optional)</label>
                        <input type="text" name="id_number" id="kycIdNumber" value="{{ old('id_number', $kyc?->id_number) }}" class="form-control font-monospace text-uppercase" placeholder="e.g. 12-digit Aadhaar number">
                        <div class="form-text small" id="kycIdHint">Optional — add an ID document number if available.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <!-- Section 3: Saving Plan -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-piggy-bank me-2 text-success"></i>Their Saving Plan</h6>
                </div>
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Usual Daily Saving (₹)</label>
                        <input type="number" step="0.01" min="0" name="daily_expected_amount" id="dailyAmountInput" value="{{ old('daily_expected_amount', $isEdit ? $pigmiCustomerAccount->daily_expected_amount : '100') }}" class="form-control" placeholder="Leave blank if it varies each day">
                    </div>
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        @foreach([50, 100, 200, 500] as $chip)
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 daily-chip" data-val="{{ $chip }}">₹{{ $chip }} / day</button>
                        @endforeach
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Savings Goal / Target Amount (₹) (Optional)</label>
                        <input type="number" step="0.01" min="0" name="target_amount" value="{{ old('target_amount', ($isEdit && (float) $pigmiCustomerAccount->target_amount > 0) ? $pigmiCustomerAccount->target_amount : '') }}" class="form-control" placeholder="Leave blank for open-ended daily savings">
                    </div>
                    <div class="row g-3">
                        <div class="{{ $isEdit ? 'col-6' : 'col-12' }}">
                            <label class="form-label fw-semibold small">Interest Rate (% p.a.) (Optional)</label>
                            <input type="number" step="0.01" min="0" max="100" name="interest_rate" value="{{ old('interest_rate', number_format((float) ($isEdit ? ($pigmiCustomerAccount->interest_rate ?? 0) : ($defaultInterestRate ?? 0)), 2, '.', '')) }}" class="form-control">
                        </div>
                        @if($isEdit)
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Account Status</label>
                            <select name="status" class="form-select">
                                <option value="ACTIVE" {{ old('status', $pigmiCustomerAccount->status) === 'ACTIVE' ? 'selected' : '' }}>ACTIVE</option>
                                <option value="INACTIVE" {{ old('status', $pigmiCustomerAccount->status) === 'INACTIVE' ? 'selected' : '' }}>INACTIVE</option>
                                <option value="COMPLETED" {{ old('status', $pigmiCustomerAccount->status) === 'COMPLETED' ? 'selected' : '' }}>COMPLETED</option>
                            </select>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Section 4: Address & Visit Notes -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-geo-alt me-2 text-success"></i>Where to Visit Them</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Address or Village</label>
                        <textarea name="address" rows="2" class="form-control" placeholder="House / shop name, street or village">{{ old('address', $cust?->address) }}</textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">PIN Code</label>
                        <input type="text" name="pin_code" value="{{ old('pin_code', $cust?->pin_code) }}" maxlength="6" inputmode="numeric" class="form-control font-monospace" placeholder="6-digit PIN code (e.g. 560001)">
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold small">Best Time to Visit / Notes (Optional)</label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="e.g. Morning before 10 AM at their grocery shop">{{ old('notes', $pigmiCustomerAccount?->notes) }}</textarea>
                    </div>
                </div>
            </div>

            <!-- Actions -->
            <div class="d-grid gap-2">
                @if(! $isEdit && $autoAssignAllowed)
                    <button type="submit" name="submit_action" value="collect" class="btn btn-dark py-2 fw-semibold">
                        <i class="bi bi-qr-code-scan me-1"></i> Save &amp; Collect First Deposit
                    </button>
                    <button type="submit" name="submit_action" value="save" class="btn btn-outline-dark py-2 fw-semibold">
                        <i class="bi bi-check2 me-1"></i> Just Save Customer for Now
                    </button>
                @else
                    <button type="submit" class="btn btn-dark py-2 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Save Changes' : 'Register Customer' }}
                    </button>
                @endif
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    const dobInput = document.getElementById('dobInput');
    const ageBadge = document.getElementById('dobAgeBadge');
    function updateAge() {
        if (!dobInput || !ageBadge || !dobInput.value) {
            ageBadge?.classList.add('d-none');
            return;
        }
        const dob = new Date(dobInput.value);
        if (isNaN(dob.getTime())) { ageBadge.classList.add('d-none'); return; }
        const now = new Date();
        let age = now.getFullYear() - dob.getFullYear();
        const m = now.getMonth() - dob.getMonth();
        if (m < 0 || (m === 0 && now.getDate() < dob.getDate())) age--;
        if (age < 0) age = 0;
        ageBadge.textContent = `Age: ${age} yrs`;
        ageBadge.classList.remove('d-none');
    }
    dobInput?.addEventListener('change', updateAge);
    updateAge();

    const dailyInput = document.getElementById('dailyAmountInput');
    document.querySelectorAll('.daily-chip').forEach(btn => {
        btn.addEventListener('click', () => {
            if (dailyInput) dailyInput.value = btn.dataset.val;
        });
    });

    const idType = document.getElementById('kycIdType');
    const idHint = document.getElementById('kycIdHint');
    const idInput = document.getElementById('kycIdNumber');
    const hintMap = {
        AADHAAR: '12-digit Aadhaar number (digits only).',
        PAN: '10-character PAN (e.g. ABCDE1234F).',
        VOTER_ID: 'Voter ID number (e.g. ABC1234567).',
        DRIVING_LICENCE: 'Driving Licence number (e.g. KL0120200001234).',
        PASSPORT: 'Passport number (e.g. A1234567).',
        OTHER: 'Enter government ID number.',
    };
    function syncIdHint() {
        if (!idType || !idHint) return;
        idHint.textContent = hintMap[idType.value] || 'Enter ID number.';
        if (idInput) idInput.placeholder = hintMap[idType.value] || 'Enter ID number';
    }
    idType?.addEventListener('change', syncIdHint);
    syncIdHint();
})();
</script>
@endsection
