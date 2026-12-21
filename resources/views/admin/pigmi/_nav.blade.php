<div class="card mb-4 border-0 shadow-sm d-print-none">
    <div class="card-body p-2 bg-white rounded-3">
        <div class="d-flex gap-1 overflow-x-auto align-items-center" style="scrollbar-width: thin;">
            <a href="{{ route('admin.pigmi.dashboard') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.dashboard') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-speedometer2 me-1"></i> Dashboard
            </a>
            <a href="{{ route('admin.pigmi.customers') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.customers*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-people me-1"></i> Customers
            </a>
            @if(auth()->user()?->isSuperAdmin())
            <a href="{{ route('admin.pigmi.assignments') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.assignments*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-diagram-3 me-1"></i> Customer Assignments
            </a>
            @endif
            <a href="{{ route('admin.pigmi.agents') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.agents', 'admin.pigmi.agents.show') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-person-badge me-1"></i> Collection Agents
            </a>
            @if(auth()->user()?->isSuperAdmin())
            <a href="{{ route('admin.pigmi.agents.activate-existing') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.agents.activate-existing*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-person-check me-1"></i> Activate Existing
            </a>
            <a href="{{ route('admin.pigmi.agents.create-collection-agent') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.agents.create-collection-agent*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-person-plus me-1"></i> New Agent
            </a>
            <a href="{{ route('admin.pigmi.limits') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.limits*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-sliders me-1"></i> Limits
            </a>
            <a href="{{ route('admin.pigmi.interest-rates') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.interest-rates*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-percent me-1"></i> Interest Rate
            </a>
            <a href="{{ route('admin.pigmi.bank-qr') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.bank-qr*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-qr-code me-1"></i> Bank QR
            </a>
            @endif
            <a href="{{ route('admin.pigmi.verifications') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.verifications*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-shield-check me-1"></i> Verifications
            </a>
            <a href="{{ route('admin.pigmi.ledger') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.ledger*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-journal-text me-1"></i> Customer Ledger
            </a>
            <a href="{{ route('admin.pigmi.reports') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.reports*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Reports
            </a>
            <a href="{{ route('admin.pigmi.settlements') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.settlements*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-cash-coin me-1"></i> Cash Settlements
            </a>
            <a href="{{ route('admin.pigmi.audit-logs') }}"
               class="btn btn-sm text-nowrap {{ request()->routeIs('admin.pigmi.audit-logs*') ? 'btn-dark fw-semibold shadow-sm' : 'btn-light border-0 text-secondary bg-transparent' }}">
                <i class="bi bi-clock-history me-1"></i> Audit Logs
            </a>
        </div>
    </div>
</div>

@if($errors->any())
<div class="alert alert-danger border shadow-sm mb-4 d-print-none" role="alert">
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
