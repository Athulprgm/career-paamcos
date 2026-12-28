@extends('superadmin.layouts.app')

@section('page-title', 'New Collection Agent')

@section('content')
@php
    $limitFields = [
        'per_transaction_limit' => ['Per transaction (₹)', '0.01'],
        'daily_collection_limit' => ['Per day (₹)', '0.01'],
        'monthly_collection_limit' => ['Per month (₹)', '0.01'],
        'daily_transaction_limit' => ['Transactions per day', '1'],
    ];
    $openMore = $errors->hasAny(['agent_id', 'password', 'place', 'joining_date']) || old('agent_id') || old('password') || old('place');
    $openLimits = $errors->hasAny(array_keys($limitFields)) || collect(array_keys($limitFields))->contains(fn ($field) => filled(old($field)));
    $selected = array_map('intval', (array) old('customer_ids', []));
@endphp

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">New Collection Agent</h1>
        <div class="page-breadcrumb">A new login that can only do Pigmi collection</div>
    </div>
    <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>
</div>

@include('admin.pigmi._nav')

<div class="mx-auto" style="max-width: 860px;">
    <p class="small text-muted">
        Already an agent? <a href="{{ route('admin.pigmi.agents.activate-existing') }}">Turn on Pigmi collection for them</a> instead.
    </p>

    <form method="POST" action="{{ route('admin.pigmi.agents.create-collection-agent.store') }}" id="createAgentForm">
        @csrf

        <div class="card mb-3">
            <div class="card-body">
                <h6 class="fw-bold mb-3">Agent details</h6>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="name">Full name <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" autocomplete="off" required autofocus>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="phone">Phone <span class="text-danger">*</span></label>
                        <input type="tel" id="phone" name="phone" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" inputmode="tel" autocomplete="off" required>
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="email">Login email <span class="text-danger">*</span></label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" autocomplete="off" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="branch_id">Branch</label>
                        <select id="branch_id" name="branch_id" class="form-select @error('branch_id') is-invalid @enderror">
                            <option value="">All branches (free field)</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>
                            @endforeach
                        </select>
                        @error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <details class="mt-3" @if($openMore) open @endif>
                    <summary class="small fw-semibold">More options (Agent ID, password, place, joining date)</summary>
                    <div class="row g-3 mt-0">
                        <div class="col-sm-6">
                            <label class="form-label" for="agent_id">Agent ID</label>
                            <input type="text" id="agent_id" name="agent_id" value="{{ old('agent_id') }}" class="form-control font-monospace @error('agent_id') is-invalid @enderror" placeholder="Automatic ({{ $nextAgentId }})" autocomplete="off">
                            @error('agent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="password">Password</label>
                            <input type="text" id="password" name="password" value="{{ old('password') }}" class="form-control @error('password') is-invalid @enderror" placeholder="Automatic" minlength="6" autocomplete="off">
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="place">Place / area</label>
                            <input type="text" id="place" name="place" value="{{ old('place') }}" class="form-control @error('place') is-invalid @enderror">
                            @error('place')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="joining_date">Joining date</label>
                            <input type="date" id="joining_date" name="joining_date" value="{{ old('joining_date', now()->toDateString()) }}" class="form-control @error('joining_date') is-invalid @enderror">
                            @error('joining_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </details>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0">Customers <span class="text-muted fw-normal">(optional)</span></h6>
                    <span class="badge bg-light text-dark border" id="selectedCount">0 selected</span>
                </div>

                @if($customers->isEmpty())
                    <div class="small text-muted">No active customers yet. You can assign them later.</div>
                @else
                    <div class="d-flex flex-wrap gap-3 align-items-center mb-2">
                        <input type="search" id="customerSearch" class="form-control form-control-sm flex-grow-1 w-auto" placeholder="Search name, customer number or mobile" aria-label="Search customers">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="unassignedOnly">
                            <label class="form-check-label small" for="unassignedOnly">Only customers without an agent</label>
                        </div>
                    </div>

                    <div class="border rounded" style="max-height: 320px; overflow-y: auto;">
                        @foreach($customers as $customer)
                            @php
                                $account = $customer->pigmiAccount;
                                $currentAgent = $account?->assignedAgent;
                            @endphp
                            <label class="d-flex align-items-center gap-2 px-3 py-2 border-bottom small customer-row"
                                   data-search="{{ mb_strtolower($customer->name.' '.$customer->customer_number.' '.$customer->mobile) }}"
                                   data-assigned="{{ $currentAgent ? 1 : 0 }}">
                                <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" class="form-check-input mt-0" @checked(in_array($customer->id, $selected, true))>
                                <span class="flex-grow-1">
                                    <strong>{{ $customer->name }}</strong>
                                    <span class="text-muted">{{ $customer->customer_number }} · {{ $customer->mobile }}</span>
                                </span>
                                @if($account && $account->status !== \App\Models\PigmiCustomerAccount::STATUS_ACTIVE)
                                    <span class="badge bg-secondary">{{ ucfirst(strtolower($account->status)) }}</span>
                                @endif
                                @if($currentAgent)
                                    <span class="badge bg-warning text-dark">With {{ $currentAgent->name }}</span>
                                @endif
                            </label>
                        @endforeach
                        <div class="p-3 small text-muted text-center d-none" id="noCustomerMatch">No matching customers.</div>
                    </div>

                    <div class="alert alert-warning small py-2 mt-2 mb-0 d-none" id="moveWarning" role="status"></div>

                    <div class="mt-3" style="max-width: 320px;">
                        <label class="form-label" for="default_target_amount">Target amount for new accounts (₹)</label>
                        <input type="number" id="default_target_amount" step="0.01" min="0" name="default_target_amount" value="{{ old('default_target_amount') }}" class="form-control @error('default_target_amount') is-invalid @enderror" placeholder="No target">
                        @error('default_target_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Customers who already have a Pigmi account keep their own target.</div>
                    </div>
                @endif
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <details @if($openLimits) open @endif>
                    <summary class="fw-bold">Collection limits <span class="text-muted fw-normal">(optional, no limit by default)</span></summary>
                    <div class="row g-3 mt-0">
                        @foreach($limitFields as $field => [$label, $step])
                            <div class="col-sm-6">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <input type="number" id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" step="{{ $step }}" min="0" class="form-control @error($field) is-invalid @enderror" placeholder="No limit">
                                @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>
                </details>
            </div>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div class="form-check mb-0">
                <input type="hidden" name="send_welcome_email" value="0">
                <input class="form-check-input" type="checkbox" name="send_welcome_email" id="sendWelcomeEmail" value="1" @checked(old('send_welcome_email', '1') == '1')>
                <label class="form-check-label small" for="sendWelcomeEmail">Email the login details to the agent</label>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-light">Cancel</a>
                <button type="submit" class="btn btn-primary" id="createAgentSubmit"><i class="bi bi-person-plus me-1"></i> Create agent</button>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    const form = document.getElementById('createAgentForm');
    const submit = document.getElementById('createAgentSubmit');
    const search = document.getElementById('customerSearch');
    const unassignedOnly = document.getElementById('unassignedOnly');
    const rows = Array.from(form.querySelectorAll('.customer-row'));

    function filterCustomers() {
        const term = search.value.trim().toLowerCase();
        let visible = 0;
        rows.forEach(function (row) {
            const show = row.dataset.search.includes(term) && !(unassignedOnly.checked && row.dataset.assigned === '1');
            row.classList.toggle('d-none', !show);
            visible += show ? 1 : 0;
        });
        document.getElementById('noCustomerMatch').classList.toggle('d-none', visible > 0);
    }

    function summariseSelection() {
        const chosen = rows.filter(function (row) { return row.querySelector('input').checked; });
        const moving = chosen.filter(function (row) { return row.dataset.assigned === '1'; }).length;
        const warning = document.getElementById('moveWarning');
        document.getElementById('selectedCount').textContent = chosen.length + ' selected';
        if (warning) {
            warning.classList.toggle('d-none', moving === 0);
            warning.textContent = moving + ' selected customer(s) will be moved from their current agent to this new agent.';
        }
    }

    if (search) {
        search.addEventListener('input', filterCustomers);
        // Enter in the search box must not create the agent.
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') { event.preventDefault(); }
        });
        unassignedOnly.addEventListener('change', filterCustomers);
    }
    form.addEventListener('change', summariseSelection);
    // A field inside a closed section cannot show the browser's validation message.
    form.addEventListener('invalid', function (event) {
        event.target.closest('details')?.setAttribute('open', '');
    }, true);
    form.addEventListener('submit', function () { submit.disabled = true; });
    window.addEventListener('pageshow', function () { submit.disabled = false; });
    summariseSelection();
})();
</script>
@endsection
