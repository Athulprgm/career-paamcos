@extends('superadmin.layouts.app')

@section('page-title', 'Agent Cash Settlements')

@section('content')
<div class="container-fluid py-3">
    <h4 class="fw-bold mb-1">Agent Cash Collection & Settlements</h4>
    <p class="text-muted small mb-3">Track verified cash collections vs settled amounts per collection agent.</p>

    @include('admin.pigmi._nav')

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm">
            <ul class="mb-0 ps-3 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Record Cash Settlement</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.pigmi.settlements.store') }}" class="row g-2">
                        @csrf
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Collection Agent</label>
                            <select name="agent_id" class="form-select form-select-sm" required>
                                <option value="">-- Select Agent --</option>
                                @foreach($agents as $agent)
                                    <option value="{{ $agent->id }}">{{ $agent->name }} ({{ $agent->agent_id }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Settled Amount (₹)</label>
                            <input type="number" step="0.01" min="0.01" name="settled_amount" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Settlement Date</label>
                            <input type="date" name="settlement_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Reference / Voucher No</label>
                            <input type="text" name="reference_number" class="form-control form-control-sm" placeholder="Optional bank/cash voucher ref">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Notes</label>
                            <textarea name="notes" rows="2" class="form-control form-control-sm"></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-dark btn-sm w-100">Record Settlement</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Agent Cash Balances</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Agent</th>
                                    <th class="text-end">Cash Collected</th>
                                    <th class="text-end">Settled</th>
                                    <th class="text-end">Pending Settlement</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($agentSummaries as $row)
                                    <tr>
                                        <td class="small fw-semibold">{{ $row['agent']->name }} <span class="text-muted">({{ $row['agent']->agent_id }})</span></td>
                                        <td class="text-end small">₹{{ number_format($row['total_cash_collected'], 2) }}</td>
                                        <td class="text-end small text-success">₹{{ number_format($row['total_settled'], 2) }}</td>
                                        <td class="text-end small fw-bold {{ $row['pending_settlement'] > 0 ? 'text-danger' : 'text-muted' }}">
                                            ₹{{ number_format($row['pending_settlement'], 2) }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center py-3 text-muted">No agents found.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Settlement History</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Settlement #</th>
                            <th>Date</th>
                            <th>Agent</th>
                            <th class="text-end">Amount</th>
                            <th>Reference</th>
                            <th>Received By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($settlements as $s)
                            <tr>
                                <td class="small fw-semibold">{{ $s->settlement_number }}</td>
                                <td class="small">{{ $s->settlement_date?->format('d M Y') }}</td>
                                <td class="small">{{ $s->agent?->name }}</td>
                                <td class="text-end small fw-bold">₹{{ number_format((float)$s->settled_amount, 2) }}</td>
                                <td class="small text-muted">{{ $s->reference_number ?? '—' }}</td>
                                <td class="small text-muted">{{ $s->receivedBy?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-3 text-muted">No settlements recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($settlements->hasPages())
            <div class="card-footer bg-white">{{ $settlements->links() }}</div>
        @endif
    </div>
</div>
@endsection
