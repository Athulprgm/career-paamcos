@extends('superadmin.layouts.app')

@section('title', 'Customer Assignments — Collection Module')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1">Customer & Deposit Account Assignments</h4>
            <p class="text-muted small mb-0">Super Admin exclusive control for assigning customers and deposit schemes to collection agents.</p>
        </div>
    </div>

    @include('admin.pigmi._nav')

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
    @endif

    {{-- Filter Bar --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.pigmi.assignments') }}" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Search Customer</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Name, ID, Mobile...">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Deposit Scheme</label>
                    <select name="scheme_id" class="form-select form-select-sm">
                        <option value="">All Schemes</option>
                        @foreach($schemes as $scheme)
                            <option value="{{ $scheme->id }}" @selected(request('scheme_id') == $scheme->id)>{{ $scheme->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Assigned Agent</label>
                    <select name="agent_id" class="form-select form-select-sm">
                        <option value="">All Agents</option>
                        @foreach($agents as $agent)
                            <option value="{{ $agent->id }}" @selected(request('agent_id') == $agent->id)>{{ $agent->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="assignment_status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="assigned" @selected(request('assignment_status') === 'assigned')>Assigned</option>
                        <option value="unassigned" @selected(request('assignment_status') === 'unassigned')>Unassigned</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-dark btn-sm flex-grow-1">Filter</button>
                    <a href="{{ route('admin.pigmi.assignments') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    {{-- Bulk Assignment --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-2 fw-semibold">Bulk Customer Assignment</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.pigmi.assignments.bulk') }}" id="bulkAssignForm" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Select Target Agent</label>
                    <select name="agent_id" class="form-select form-select-sm" required>
                        <option value="">-- Choose Collection Agent --</option>
                        @foreach($agents as $agent)
                            <option value="{{ $agent->id }}">{{ $agent->name }} ({{ $agent->agent_id }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Reason / Note</label>
                    <input type="text" name="reason" class="form-control form-control-sm" placeholder="Optional assignment note">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-success btn-sm w-100">Assign Selected Customers</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Customers & Accounts Table --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 36px;"><input type="checkbox" id="selectAllCustomers"></th>
                            <th>Customer</th>
                            <th>Pigmi & Deposit Accounts</th>
                            <th>Current Assignment</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $customer)
                            @php
                                $custAssignments = $activeAssignments->get($customer->id, collect());
                            @endphp
                            <tr>
                                <td>
                                    <input type="checkbox" form="bulkAssignForm" name="customer_ids[]" value="{{ $customer->id }}" class="customer-checkbox">
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $customer->name }}</div>
                                    <div class="small text-muted">{{ $customer->customer_number }} • {{ $customer->mobile }}</div>
                                </td>
                                <td>
                                    @if($customer->pigmiAccount)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle mb-1">
                                            Pigmi: {{ $customer->pigmiAccount->pigmi_account_number }}
                                        </span>
                                    @endif
                                    @foreach($customer->deposits as $dep)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-1">
                                            {{ $dep->scheme?->name ?? $dep->deposit_type }}: {{ $dep->deposit_number }} (₹{{ number_format((float)$dep->amount, 2) }})
                                        </span>
                                    @endforeach
                                </td>
                                <td>
                                    @if($custAssignments->isNotEmpty())
                                        @foreach($custAssignments as $ca)
                                            <div class="small">
                                                <span class="badge bg-dark">{{ $ca->account_type }}</span>
                                                <strong>{{ $ca->agent?->name }}</strong>
                                            </div>
                                        @endforeach
                                    @elseif($customer->pigmiAccount?->assignedAgent)
                                        <span class="small"><strong>{{ $customer->pigmiAccount->assignedAgent->name }}</strong> (Pigmi)</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary">Unassigned</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('admin.pigmi.assignments.assign') }}" class="d-inline-flex gap-1 align-items-center">
                                        @csrf
                                        <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                                        <input type="hidden" name="assign_all" value="1">
                                        <select name="agent_id" class="form-select form-select-sm" style="width: 170px;" required>
                                            <option value="">Assign Agent...</option>
                                            @foreach($agents as $agent)
                                                <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Assign All</button>
                                    </form>
                                    @if($custAssignments->isNotEmpty() || $customer->pigmiAccount?->assigned_agent_id)
                                        <form method="POST" action="{{ route('admin.pigmi.assignments.remove') }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Remove assignment and immediately revoke agent access?')">Remove</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">No customers found matching filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($customers->hasPages())
            <div class="card-footer bg-white">{{ $customers->links() }}</div>
        @endif
    </div>

    {{-- Assignment History --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Recent Assignment History</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Scope</th>
                            <th>Action</th>
                            <th>Previous Agent</th>
                            <th>New Agent</th>
                            <th>Performed By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($histories as $h)
                            <tr>
                                <td class="small text-muted">{{ $h->created_at?->format('d M Y H:i') }}</td>
                                <td class="small fw-semibold">{{ $h->customer?->name }}</td>
                                <td><span class="badge bg-light text-dark border">{{ $h->account_type }}</span></td>
                                <td><span class="badge bg-info-subtle text-info">{{ $h->action }}</span></td>
                                <td class="small">{{ $h->previousAgent?->name ?? '—' }}</td>
                                <td class="small">{{ $h->newAgent?->name ?? '—' }}</td>
                                <td class="small text-muted">{{ $h->performedBy?->name ?? 'System' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-3 text-muted">No assignment history yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('selectAllCustomers')?.addEventListener('change', function (e) {
    document.querySelectorAll('.customer-checkbox').forEach(cb => cb.checked = e.target.checked);
});
</script>
@endsection
