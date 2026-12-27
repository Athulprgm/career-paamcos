@php
    $pigmiSubNavAgent = auth()->user()?->agentProfile;
    $pigmiSubNavCanRegister = (bool) ($pigmiSubNavAgent?->pigmiSetting?->allowsCustomerRegistration() ?? true);
@endphp
<div class="card mb-4 border-0 shadow-sm d-print-none">
    <div class="card-body p-2 rounded-3" style="background: var(--card-bg, #fff);">
        <div class="d-flex gap-1 overflow-x-auto align-items-center" style="scrollbar-width: thin;">
            <a href="{{ route('agent.pigmi.dashboard') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.dashboard') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-speedometer2 me-1"></i> Hub
            </a>
            <a href="{{ route('agent.pigmi.collect') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.collect') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-qr-code-scan me-1"></i> Collect Pigmi
            </a>
            <a href="{{ route('agent.pigmi.customers.index') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.customers.index', 'agent.pigmi.customers.show', 'agent.pigmi.customers.edit') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-people me-1"></i> My Customers
            </a>
            @if($pigmiSubNavCanRegister)
            <a href="{{ route('agent.pigmi.customers.create') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.customers.create') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-person-plus me-1"></i> Add Customer
            </a>
            @endif
            <a href="{{ route('agent.pigmi.history') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.history', 'agent.pigmi.collections.*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-clock-history me-1"></i> Pigmi History
            </a>
            <span class="vr mx-1 opacity-25"></span>
            <a href="{{ route('agent.pigmi.deposits.index') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.deposits.index') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-layers me-1"></i> Deposit Accounts
            </a>
            <a href="{{ route('agent.pigmi.deposits.collect') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.deposits.collect', 'agent.pigmi.deposits.collect-account') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-cash-stack me-1"></i> Collect Deposit
            </a>
            <a href="{{ route('agent.pigmi.deposit-collections.index') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('agent.pigmi.deposit-collections.*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-journal-check me-1"></i> Deposit History
            </a>
        </div>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4 d-print-none" role="alert">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span><i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}</span>
            @if(session('last_collection_id'))
                <div class="d-flex gap-2">
                    <a href="{{ route('agent.pigmi.collections.show', session('last_collection_id')) }}" class="btn btn-sm btn-success py-0 px-2">View Details</a>
                    <a href="{{ route('agent.pigmi.collections.receipt', session('last_collection_id')) }}" class="btn btn-sm btn-outline-success py-0 px-2">Receipt / Ack</a>
                </div>
            @endif
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm mb-4 d-print-none" role="alert">
        <div class="d-flex align-items-start gap-2">
            <i class="bi bi-exclamation-triangle-fill fs-5 mt-0"></i>
            <div>
                <div class="fw-bold mb-1">Please fix the following errors:</div>
                <ul class="mb-0 ps-3 small">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif
