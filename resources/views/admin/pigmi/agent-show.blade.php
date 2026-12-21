@extends('superadmin.layouts.app')

@section('page-title', 'Collection Agent — ' . $agent->name)

@section('content')
@php
    $setting = $agent->pigmiSetting;
    $isDedicated = (bool) ($setting?->is_pigmi_only ?? false);
    $isEnabled = (bool) ($setting?->is_pigmi_enabled ?? false);

    $dailyLimit = $limitUsage['daily_collection_limit'];
    $dailyUsed = $limitUsage['today_used_amount'];
    $dailyPct = ($dailyLimit !== null && $dailyLimit > 0) ? min(100, round(($dailyUsed / $dailyLimit) * 100, 1)) : null;

    $monthlyLimit = $limitUsage['monthly_collection_limit'];
    $monthlyUsed = $limitUsage['month_used_amount'];
    $monthlyPct = ($monthlyLimit !== null && $monthlyLimit > 0) ? min(100, round(($monthlyUsed / $monthlyLimit) * 100, 1)) : null;

    $dailyTxnLimit = $limitUsage['daily_transaction_limit'];
    $dailyTxnUsed = $limitUsage['today_used_count'];
    $dailyTxnPct = ($dailyTxnLimit !== null && $dailyTxnLimit > 0) ? min(100, round(($dailyTxnUsed / $dailyTxnLimit) * 100, 1)) : null;
@endphp

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h1 class="page-title mb-0">{{ $agent->name }}</h1>
            @if($isDedicated)
                <span class="badge bg-info text-dark">Dedicated Collection Agent</span>
            @else
                <span class="badge bg-light text-dark border">Normal Agent + Pigmi</span>
            @endif
            <span class="badge {{ $isEnabled ? 'bg-success' : 'bg-secondary' }}">
                Pigmi {{ $isEnabled ? 'Enabled' : 'Disabled' }}
            </span>
        </div>
        <div class="page-breadcrumb">
            Pigmi Collection /
            <a href="{{ route('admin.pigmi.agents') }}" style="color:inherit;">Collection Agents</a> /
            <span class="font-monospace">{{ $agent->agent_id }}</span>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'ALL', 'agent_id' => $agent->id]) }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-receipt me-1"></i> All Collections
        </a>
        <a href="{{ route('admin.pigmi.customers', ['agent_id' => $agent->id]) }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-people me-1"></i> Assigned Customers ({{ $assignedAccounts->count() }})
        </a>
        @if(!$isDedicated)
            <a href="{{ route('admin.agents.show', $agent) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-person-vcard me-1"></i> Normal Agent Profile
            </a>
        @endif
        @if(auth()->user()?->isSuperAdmin() && $agent->pigmiSetting)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold"><i class="bi bi-shield-lock me-1"></i> Granular Collection & Scheme Permissions (Super Admin)</h6>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.pigmi.limits.update', $agent) }}">
            @csrf
            <input type="hidden" name="permissions_form_submitted" value="1">
            <input type="hidden" name="is_pigmi_enabled" value="{{ $agent->pigmiSetting->is_pigmi_enabled ? 1 : 0 }}">
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="pigmi_daily_enabled" value="1" id="permPigmiDaily" @checked($agent->pigmiSetting->allowsPigmiDaily())>
                        <label class="form-check-label fw-semibold" for="permPigmiDaily">Pigmi Daily Collection</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_cash" value="1" id="permCash" @checked($agent->pigmiSetting->allowsCash())>
                        <label class="form-check-label fw-semibold" for="permCash">Allow Cash Payments</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_upi" value="1" id="permUpi" @checked($agent->pigmiSetting->allowsUpi())>
                        <label class="form-check-label fw-semibold" for="permUpi">Allow UPI QR Payments</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_new_customer_registration" value="1" id="permReg" @checked($agent->pigmiSetting->allowsCustomerRegistration())>
                        <label class="form-check-label fw-semibold" for="permReg">Allow New Customer Registration</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="auto_assign_registered_customers" value="1" id="permAutoAssign" @checked($agent->pigmiSetting->allowsAutoAssign())>
                        <label class="form-check-label fw-semibold" for="permAutoAssign">Auto-Assign Registered Customers</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_all_schemes" value="1" id="permAllSchemes" @checked($agent->pigmiSetting->allowsAllSchemes())>
                        <label class="form-check-label fw-semibold" for="permAllSchemes">Allow All Active Deposit Schemes</label>
                    </div>
                </div>
            </div>

            @if(isset($schemes) && $schemes->isNotEmpty())
            <div class="border rounded p-3 bg-light mb-3">
                <div class="small fw-semibold mb-2 text-muted">Individual Deposit Scheme Permissions (applies when "Allow All Active Deposit Schemes" is unchecked):</div>
                <div class="row g-2">
                    @foreach($schemes as $scheme)
                        <div class="col-md-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="scheme_ids[]" value="{{ $scheme->id }}" id="scheme_{{ $scheme->id }}" @checked(in_array($scheme->id, $enabledSchemeIds ?? []))>
                                <label class="form-check-label small" for="scheme_{{ $scheme->id }}">{{ $scheme->name }} ({{ $scheme->code }})</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-check2-circle me-1"></i> Save Agent Permissions</button>
        </form>
    </div>
</div>
@endif

@if(auth()->user()?->isSuperAdmin())
            <a href="{{ route('admin.pigmi.limits', ['agent_id' => $agent->id]) }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-sliders me-1"></i> Limits
            </a>
            <button type="button" class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#editCollectionAgentModal">
                <i class="bi bi-pencil me-1"></i> Edit Details
            </button>
            <form method="POST" action="{{ route('admin.pigmi.agents.toggle-status', $agent) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm {{ $isEnabled ? 'btn-outline-warning' : 'btn-outline-success' }}">
                    <i class="bi {{ $isEnabled ? 'bi-pause-circle' : 'bi-play-circle' }} me-1"></i>
                    {{ $isEnabled ? 'Disable Pigmi' : 'Enable Pigmi' }}
                </button>
            </form>
        @endif
        <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

@include('admin.pigmi._nav')

<!-- KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon emerald"><i class="bi bi-calendar-check"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ number_format($collectionStats['today_verified_amount'], 2) }}</div>
                <div class="stat-label">Today's Verified ({{ $collectionStats['today_verified_count'] }} txns)</div>
                <div class="small text-muted num-tabular mt-1" style="font-size: 0.72rem;">
                    Cash: ₹{{ number_format($collectionStats['today_cash_amount'], 0) }} &bull; UPI: ₹{{ number_format($collectionStats['today_upi_amount'], 0) }}
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon dark"><i class="bi bi-calendar-range"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ number_format($collectionStats['month_verified_amount'], 2) }}</div>
                <div class="stat-label">This Month Verified ({{ $collectionStats['month_verified_count'] }} txns)</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon dark"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ number_format($collectionStats['total_verified_amount'], 2) }}</div>
                <div class="stat-label">Total Verified ({{ $collectionStats['total_verified_count'] }} txns)</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-value num-tabular">₹{{ number_format($collectionStats['pending_amount'], 2) }}</div>
                <div class="stat-label">Pending Verification ({{ $collectionStats['pending_count'] }})</div>
                <div class="small text-muted num-tabular mt-1" style="font-size: 0.72rem;">
                    Assigned Customers: {{ $assignedAccounts->count() }}
                    @if($collectionStats['rejected_count'] > 0)
                        &bull; Rejected: {{ $collectionStats['rejected_count'] }}
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Left Column: Agent Profile & Portal Access -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-person-badge me-1"></i> Collection Agent Profile</h6>
                <span class="{{ $agent->getStatusBadgeClass() }}">{{ ucfirst($agent->status) }}</span>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 pb-3 mb-3 border-bottom">
                    @if($agent->profile_image_url)
                        <img src="{{ $agent->profile_image_url }}" alt="{{ $agent->name }}" class="rounded-circle object-fit-cover" style="width:56px;height:56px;">
                    @else
                        <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width:56px;height:56px;background:linear-gradient(135deg,#14532D 0%,#0F3F22 100%);font-size:1.2rem;">
                            {{ strtoupper(substr($agent->name, 0, 1)) }}
                        </div>
                    @endif
                    <div>
                        <div class="fw-bold fs-6">{{ $agent->name }}</div>
                        <div class="small text-muted font-monospace">{{ $agent->agent_id }}</div>
                        <div class="small text-muted">
                            {{ $isDedicated ? 'Dedicated Pigmi Collection Agent (Pigmi Only)' : 'Existing Normal Agent with Pigmi Access' }}
                        </div>
                    </div>
                </div>

                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted mb-2">Phone</dt>
                    <dd class="col-7 mb-2 num-tabular">
                        <a href="tel:{{ $agent->phone }}" class="text-decoration-none text-body">{{ $agent->phone ?: '—' }}</a>
                    </dd>

                    <dt class="col-5 text-muted mb-2">Login Email</dt>
                    <dd class="col-7 mb-2">
                        @if($agent->email)
                            <a href="mailto:{{ $agent->email }}" class="text-decoration-none text-body">{{ $agent->email }}</a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </dd>

                    <dt class="col-5 text-muted mb-2">Branch</dt>
                    <dd class="col-7 mb-2">
                        @if($agent->branch)
                            <span class="fw-medium">{{ $agent->branch->name }}</span>
                            <span class="text-muted font-monospace">({{ $agent->branch->code }})</span>
                        @else
                            <span class="badge bg-light text-primary border">Free Field</span>
                        @endif
                    </dd>

                    <dt class="col-5 text-muted mb-2">Place / Area</dt>
                    <dd class="col-7 mb-2">{{ $agent->place ?: '—' }}</dd>

                    <dt class="col-5 text-muted mb-2">Address</dt>
                    <dd class="col-7 mb-2">{{ $agent->address ?: '—' }}</dd>

                    <dt class="col-5 text-muted mb-2">Joining Date</dt>
                    <dd class="col-7 mb-2 num-tabular">{{ $agent->joining_date ? $agent->joining_date->format('d M Y') : '—' }}</dd>

                    <dt class="col-5 text-muted mb-2">Pigmi Activated</dt>
                    <dd class="col-7 mb-2 num-tabular">{{ $setting?->activated_at ? $setting->activated_at->format('d M Y, h:i A') : '—' }}</dd>

                    <dt class="col-5 text-muted mb-0">Notes</dt>
                    <dd class="col-7 mb-0">{{ $setting?->notes ?: '—' }}</dd>
                </dl>

                <hr class="my-3">

                <div>
                    <label class="form-label small text-muted fw-semibold mb-1">Agent Portal / App Login URL</label>
                    <div class="input-group input-group-sm">
                        <input type="text" readonly id="collectionAgentLoginUrl" value="{{ $agentLoginLink }}" class="form-control font-monospace bg-light">
                        <button type="button" class="btn btn-dark" onclick="copyCollectionAgentLoginUrl()">
                            <i class="bi bi-clipboard me-1" id="copyCollectionLinkIcon"></i>
                            <span id="copyCollectionLinkText">Copy</span>
                        </button>
                    </div>
                    <div class="small text-muted mt-1">Sign in using Agent ID (<span class="font-monospace">{{ $agent->agent_id }}</span>) or registered email.</div>
                </div>

                @include('superadmin.agent-passwords._inline-credential-box', ['agent' => $agent])
            </div>
        </div>
    </div>

    <!-- Right Column: Collection Limits & Live Usage -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-sliders me-1"></i> Collection Limits &amp; Live Usage</h6>
                @if(auth()->user()?->isSuperAdmin() && $agent->pigmiSetting)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold"><i class="bi bi-shield-lock me-1"></i> Granular Collection & Scheme Permissions (Super Admin)</h6>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.pigmi.limits.update', $agent) }}">
            @csrf
            <input type="hidden" name="permissions_form_submitted" value="1">
            <input type="hidden" name="is_pigmi_enabled" value="{{ $agent->pigmiSetting->is_pigmi_enabled ? 1 : 0 }}">
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="pigmi_daily_enabled" value="1" id="permPigmiDaily" @checked($agent->pigmiSetting->allowsPigmiDaily())>
                        <label class="form-check-label fw-semibold" for="permPigmiDaily">Pigmi Daily Collection</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_cash" value="1" id="permCash" @checked($agent->pigmiSetting->allowsCash())>
                        <label class="form-check-label fw-semibold" for="permCash">Allow Cash Payments</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_upi" value="1" id="permUpi" @checked($agent->pigmiSetting->allowsUpi())>
                        <label class="form-check-label fw-semibold" for="permUpi">Allow UPI QR Payments</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_new_customer_registration" value="1" id="permReg" @checked($agent->pigmiSetting->allowsCustomerRegistration())>
                        <label class="form-check-label fw-semibold" for="permReg">Allow New Customer Registration</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="auto_assign_registered_customers" value="1" id="permAutoAssign" @checked($agent->pigmiSetting->allowsAutoAssign())>
                        <label class="form-check-label fw-semibold" for="permAutoAssign">Auto-Assign Registered Customers</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_all_schemes" value="1" id="permAllSchemes" @checked($agent->pigmiSetting->allowsAllSchemes())>
                        <label class="form-check-label fw-semibold" for="permAllSchemes">Allow All Active Deposit Schemes</label>
                    </div>
                </div>
            </div>

            @if(isset($schemes) && $schemes->isNotEmpty())
            <div class="border rounded p-3 bg-light mb-3">
                <div class="small fw-semibold mb-2 text-muted">Individual Deposit Scheme Permissions (applies when "Allow All Active Deposit Schemes" is unchecked):</div>
                <div class="row g-2">
                    @foreach($schemes as $scheme)
                        <div class="col-md-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="scheme_ids[]" value="{{ $scheme->id }}" id="scheme_{{ $scheme->id }}" @checked(in_array($scheme->id, $enabledSchemeIds ?? []))>
                                <label class="form-check-label small" for="scheme_{{ $scheme->id }}">{{ $scheme->name }} ({{ $scheme->code }})</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-check2-circle me-1"></i> Save Agent Permissions</button>
        </form>
    </div>
</div>
@endif

@if(auth()->user()?->isSuperAdmin())
                    <a href="{{ route('admin.pigmi.limits', ['agent_id' => $agent->id]) }}" class="btn btn-outline-dark btn-sm">
                        Configure Limits
                    </a>
                @endif
            </div>
            <div class="card-body">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <div class="p-3 rounded border bg-light h-100">
                            <div class="small text-muted">Per Transaction Limit</div>
                            <div class="fs-5 fw-bold num-tabular mt-1">
                                {{ $limitUsage['per_transaction_limit'] !== null ? '₹'.number_format($limitUsage['per_transaction_limit'], 2) : 'Unlimited' }}
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-3 rounded border bg-light h-100">
                            <div class="small text-muted">Max Collectable Right Now</div>
                            <div class="fs-5 fw-bold text-success num-tabular mt-1">
                                {{ $limitUsage['effective_max_collectable_now'] !== null ? '₹'.number_format($limitUsage['effective_max_collectable_now'], 2) : 'Unlimited' }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Daily Collection Usage -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold">Daily Collection Limit</span>
                        <span class="num-tabular">
                            ₹{{ number_format($dailyUsed, 2) }}
                            / {{ $dailyLimit !== null ? '₹'.number_format($dailyLimit, 2) : 'Unlimited' }}
                        </span>
                    </div>
                    @if($dailyPct !== null)
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar {{ $dailyPct >= 90 ? 'bg-danger' : ($dailyPct >= 70 ? 'bg-warning' : 'bg-success') }}"
                                 role="progressbar" style="width: {{ $dailyPct }}%"></div>
                        </div>
                        <div class="small text-muted mt-1 num-tabular">
                            Remaining today: ₹{{ number_format((float) $limitUsage['remaining_daily_amount'], 2) }} ({{ $dailyPct }}% used)
                        </div>
                    @else
                        <div class="small text-muted">No daily amount cap configured.</div>
                    @endif
                </div>

                <!-- Monthly Collection Usage -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold">Monthly Collection Limit</span>
                        <span class="num-tabular">
                            ₹{{ number_format($monthlyUsed, 2) }}
                            / {{ $monthlyLimit !== null ? '₹'.number_format($monthlyLimit, 2) : 'Unlimited' }}
                        </span>
                    </div>
                    @if($monthlyPct !== null)
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar {{ $monthlyPct >= 90 ? 'bg-danger' : ($monthlyPct >= 70 ? 'bg-warning' : 'bg-primary') }}"
                                 role="progressbar" style="width: {{ $monthlyPct }}%"></div>
                        </div>
                        <div class="small text-muted mt-1 num-tabular">
                            Remaining this month: ₹{{ number_format((float) $limitUsage['remaining_monthly_amount'], 2) }} ({{ $monthlyPct }}% used)
                        </div>
                    @else
                        <div class="small text-muted">No monthly amount cap configured.</div>
                    @endif
                </div>

                <!-- Daily Transaction Count -->
                <div class="mb-0">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold">Daily Transaction Count</span>
                        <span class="num-tabular">
                            {{ $dailyTxnUsed }} / {{ $dailyTxnLimit !== null ? $dailyTxnLimit.' txns' : 'Unlimited' }}
                        </span>
                    </div>
                    @if($dailyTxnPct !== null)
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar {{ $dailyTxnPct >= 90 ? 'bg-danger' : ($dailyTxnPct >= 70 ? 'bg-warning' : 'bg-dark') }}"
                                 role="progressbar" style="width: {{ $dailyTxnPct }}%"></div>
                        </div>
                        <div class="small text-muted mt-1 num-tabular">
                            Remaining today: {{ $limitUsage['remaining_daily_transactions'] }} transactions
                        </div>
                    @else
                        <div class="small text-muted">No daily transaction count cap configured.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Assigned Pigmi Customers -->
<div class="card mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><i class="bi bi-people me-1"></i> Assigned Pigmi Customers</h6>
        <span class="small text-muted">{{ $assignedAccounts->count() }} {{ Str::plural('account', $assignedAccounts->count()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($assignedAccounts->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Account No</th>
                            <th>Customer</th>
                            <th>Branch</th>
                            <th class="text-end">Daily Expected</th>
                            <th class="text-end">Target</th>
                            <th class="text-end">Verified Deposits</th>
                            <th class="text-end">Outstanding</th>
                            <th>Status</th>
                            <th class="text-end">Ledger</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($assignedAccounts as $acc)
                            <tr>
                                <td class="font-monospace small">{{ $acc->pigmi_account_number }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $acc->customer?->name ?? '—' }}</div>
                                    <div class="small text-muted num-tabular">{{ $acc->customer?->mobile ?? '' }}</div>
                                </td>
                                <td>{{ $acc->branch?->name ?? '—' }}</td>
                                <td class="text-end num-tabular">₹{{ number_format((float) $acc->daily_expected_amount, 2) }}</td>
                                <td class="text-end num-tabular">₹{{ number_format((float) $acc->target_amount, 2) }}</td>
                                <td class="text-end num-tabular fw-semibold text-success">₹{{ number_format((float) $acc->total_verified_deposits, 2) }}</td>
                                <td class="text-end num-tabular">₹{{ number_format((float) $acc->outstanding_balance, 2) }}</td>
                                <td>
                                    <span class="badge {{ $acc->status === 'ACTIVE' ? 'bg-success' : ($acc->status === 'COMPLETED' ? 'bg-primary' : 'bg-secondary') }}">
                                        {{ $acc->status }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.pigmi.ledger.show', $acc) }}" class="btn btn-outline-dark btn-sm">
                                        View Ledger
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-4 text-center text-muted small">
                No Pigmi customer accounts are currently assigned to this collection agent.
            </div>
        @endif
    </div>
</div>

<!-- Recent Pigmi Collections -->
<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold"><i class="bi bi-clock-history me-1"></i> Recent Pigmi Collections</h6>
        <a href="{{ route('admin.pigmi.verifications', ['status' => 'ALL', 'agent_id' => $agent->id]) }}" class="btn btn-outline-dark btn-sm">
            View All
        </a>
    </div>
    <div class="card-body p-0">
        @if($recentCollections->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th>Receipt No</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th class="text-end">Amount</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th class="text-end">Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentCollections as $col)
                            <tr>
                                <td class="font-monospace small">{{ $col->receipt_number ?? '#'.$col->id }}</td>
                                <td class="num-tabular small">{{ $col->collection_date ? $col->collection_date->format('d M Y') : '—' }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $col->customer?->name ?? '—' }}</div>
                                    <div class="small text-muted font-monospace">{{ $col->pigmiCustomerAccount?->pigmi_account_number ?? '' }}</div>
                                </td>
                                <td class="text-end num-tabular fw-bold">₹{{ number_format((float) $col->amount, 2) }}</td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $col->payment_method }}</span>
                                </td>
                                <td>
                                    @if($col->status === \App\Models\PigmiCollection::STATUS_VERIFIED)
                                        <span class="badge bg-success">Verified</span>
                                    @elseif($col->status === \App\Models\PigmiCollection::STATUS_PENDING)
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    @else
                                        <span class="badge bg-danger">Rejected</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.pigmi.collections.receipt', $col) }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-4 text-center text-muted small">
                No Pigmi collections recorded for this agent yet.
            </div>
        @endif
    </div>
</div>

@if(auth()->user()?->isSuperAdmin() && $agent->pigmiSetting)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold"><i class="bi bi-shield-lock me-1"></i> Granular Collection & Scheme Permissions (Super Admin)</h6>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.pigmi.limits.update', $agent) }}">
            @csrf
            <input type="hidden" name="permissions_form_submitted" value="1">
            <input type="hidden" name="is_pigmi_enabled" value="{{ $agent->pigmiSetting->is_pigmi_enabled ? 1 : 0 }}">
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="pigmi_daily_enabled" value="1" id="permPigmiDaily" @checked($agent->pigmiSetting->allowsPigmiDaily())>
                        <label class="form-check-label fw-semibold" for="permPigmiDaily">Pigmi Daily Collection</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_cash" value="1" id="permCash" @checked($agent->pigmiSetting->allowsCash())>
                        <label class="form-check-label fw-semibold" for="permCash">Allow Cash Payments</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_upi" value="1" id="permUpi" @checked($agent->pigmiSetting->allowsUpi())>
                        <label class="form-check-label fw-semibold" for="permUpi">Allow UPI QR Payments</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_new_customer_registration" value="1" id="permReg" @checked($agent->pigmiSetting->allowsCustomerRegistration())>
                        <label class="form-check-label fw-semibold" for="permReg">Allow New Customer Registration</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="auto_assign_registered_customers" value="1" id="permAutoAssign" @checked($agent->pigmiSetting->allowsAutoAssign())>
                        <label class="form-check-label fw-semibold" for="permAutoAssign">Auto-Assign Registered Customers</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_all_schemes" value="1" id="permAllSchemes" @checked($agent->pigmiSetting->allowsAllSchemes())>
                        <label class="form-check-label fw-semibold" for="permAllSchemes">Allow All Active Deposit Schemes</label>
                    </div>
                </div>
            </div>

            @if(isset($schemes) && $schemes->isNotEmpty())
            <div class="border rounded p-3 bg-light mb-3">
                <div class="small fw-semibold mb-2 text-muted">Individual Deposit Scheme Permissions (applies when "Allow All Active Deposit Schemes" is unchecked):</div>
                <div class="row g-2">
                    @foreach($schemes as $scheme)
                        <div class="col-md-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="scheme_ids[]" value="{{ $scheme->id }}" id="scheme_{{ $scheme->id }}" @checked(in_array($scheme->id, $enabledSchemeIds ?? []))>
                                <label class="form-check-label small" for="scheme_{{ $scheme->id }}">{{ $scheme->name }} ({{ $scheme->code }})</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-check2-circle me-1"></i> Save Agent Permissions</button>
        </form>
    </div>
</div>
@endif

@if(auth()->user()?->isSuperAdmin())
<!-- Edit Collection Agent Modal -->
<div class="modal fade" id="editCollectionAgentModal" tabindex="-1" aria-labelledby="editCollectionAgentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('admin.pigmi.agents.update', $agent) }}" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="editCollectionAgentModalLabel">Edit Collection Agent — {{ $agent->name }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $agent->name) }}" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Phone <span class="text-danger">*</span></label>
                        <input type="text" name="phone" value="{{ old('phone', $agent->phone) }}" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Login Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" value="{{ old('email', $agent->email) }}" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Branch</label>
                        <select name="branch_id" class="form-select">
                            <option value="">Free Field (Cross Branch)</option>
                            @foreach($branches as $br)
                                <option value="{{ $br->id }}" {{ old('branch_id', $agent->branch_id) == $br->id ? 'selected' : '' }}>
                                    {{ $br->name }} ({{ $br->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Place / Area</label>
                        <input type="text" name="place" value="{{ old('place', $agent->place) }}" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Joining Date</label>
                        <input type="date" name="joining_date" value="{{ old('joining_date', $agent->joining_date?->toDateString()) }}" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Account Status</label>
                        <select name="status" class="form-select" required>
                            <option value="active" {{ old('status', $agent->status) === 'active' ? 'selected' : '' }}>Active</option>
                            <option value="inactive" {{ old('status', $agent->status) === 'inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Address</label>
                        <input type="text" name="address" value="{{ old('address', $agent->address) }}" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Reset Password (optional)</label>
                        <input type="text" name="password" class="form-control" placeholder="Leave blank to keep existing password">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-check-lg me-1"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    function copyCollectionAgentLoginUrl() {
        var input = document.getElementById('collectionAgentLoginUrl');
        var icon = document.getElementById('copyCollectionLinkIcon');
        var text = document.getElementById('copyCollectionLinkText');
        if (!input) return;

        input.select();
        input.setSelectionRange(0, 99999);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(input.value).catch(function() { document.execCommand('copy'); });
        } else {
            document.execCommand('copy');
        }
        if (icon) icon.className = 'bi bi-check-lg me-1';
        if (text) text.textContent = 'Copied';
        setTimeout(function() {
            if (icon) icon.className = 'bi bi-clipboard me-1';
            if (text) text.textContent = 'Copy';
        }, 1800);
    }
</script>
@endpush
