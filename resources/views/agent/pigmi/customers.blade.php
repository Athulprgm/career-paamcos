@extends('superadmin.layouts.app')

@section('page-title', 'My Pigmi Customers')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">My Pigmi Customers</h1>
        <div class="page-breadcrumb">Pigmi Collection / {{ $counts['all'] }} assigned savers &bull; {{ $counts['missed_today'] }} waiting today &bull; {{ $counts['collected_today'] }} paid today</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if($usage['allow_new_customer_registration'] ?? true)
            <a href="{{ route('agent.pigmi.customers.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-person-plus me-1"></i> Add Customer
            </a>
        @endif
        <a href="{{ route('agent.pigmi.collect') }}" class="btn btn-dark btn-sm">
            <i class="bi bi-qr-code-scan me-1"></i> Collect Now
        </a>
    </div>
</div>

@include('agent.pigmi._nav')

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="btn-group btn-group-sm flex-wrap">
                <a href="{{ route('agent.pigmi.customers.index', array_filter(['search' => $search])) }}"
                   class="btn {{ $filter === '' ? 'btn-dark' : 'btn-outline-secondary' }}">All ({{ $counts['all'] }})</a>
                <a href="{{ route('agent.pigmi.customers.index', array_filter(['filter' => 'missed_today', 'search' => $search])) }}"
                   class="btn {{ $filter === 'missed_today' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-secondary' }}">Waiting Today ({{ $counts['missed_today'] }})</a>
                <a href="{{ route('agent.pigmi.customers.index', array_filter(['filter' => 'collected_today', 'search' => $search])) }}"
                   class="btn {{ $filter === 'collected_today' ? 'btn-success' : 'btn-outline-secondary' }}">Paid Today ({{ $counts['collected_today'] }})</a>
                <a href="{{ route('agent.pigmi.customers.index', array_filter(['filter' => 'active', 'search' => $search])) }}"
                   class="btn {{ $filter === 'active' ? 'btn-dark' : 'btn-outline-secondary' }}">Active ({{ $counts['active'] }})</a>
                <a href="{{ route('agent.pigmi.customers.index', array_filter(['filter' => 'completed', 'search' => $search])) }}"
                   class="btn {{ $filter === 'completed' ? 'btn-dark' : 'btn-outline-secondary' }}">Completed ({{ $counts['completed'] }})</a>
            </div>
        </div>
        <form method="GET" action="{{ route('agent.pigmi.customers.index') }}" class="d-flex gap-2">
            @if($filter !== '')
                <input type="hidden" name="filter" value="{{ $filter }}">
            @endif
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Search by name, mobile, customer number, or Pigmi A/C...">
                @if($search !== '')
                    <a href="{{ route('agent.pigmi.customers.index', array_filter(['filter' => $filter])) }}" class="btn btn-outline-secondary">Clear</a>
                @endif
            </div>
            <button type="submit" class="btn btn-dark btn-sm text-nowrap">Search</button>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 text-nowrap">
            <thead class="table-light">
                <tr>
                    <th>Customer</th>
                    <th>Pigmi A/C</th>
                    <th class="text-end">Daily Expected</th>
                    <th class="text-end">Verified Savings</th>
                    <th class="text-end">Outstanding</th>
                    <th>Today / Last Visit</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($customers as $acc)
                    @php
                        $todayAmt = (float) ($todayCollectedByAccount[$acc->id] ?? 0);
                        $pendingRow = $pendingByAccount->get($acc->id);
                        $pendingAmt = (float) ($pendingRow?->pending_sum ?? 0);
                        $paidToday = $todayAmt > 0 || ($acc->last_collection_date?->isToday() ?? false);
                        $daysAgo = $acc->last_collection_date ? (int) $acc->last_collection_date->diffInDays(\Carbon\Carbon::today()) : null;
                        $phoneDigits = preg_replace('/\D+/', '', (string) ($acc->customer?->mobile ?? ''));
                        $waDigits = strlen($phoneDigits) === 10 ? '91'.$phoneDigits : $phoneDigits;
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('agent.pigmi.customers.show', $acc) }}" class="fw-semibold text-decoration-none text-dark">
                                {{ $acc->customer?->name }}
                            </a>
                            <div class="small text-muted">{{ $acc->customer?->mobile }} &bull; {{ $acc->customer?->customer_number }}</div>
                        </td>
                        <td>
                            <span class="font-monospace small fw-semibold">{{ $acc->pigmi_account_number }}</span>
                            @if((float) $acc->interest_rate > 0)
                                <div class="small text-primary">{{ number_format((float) $acc->interest_rate, 2) }}% p.a.</div>
                            @endif
                        </td>
                        <td class="text-end num-tabular">
                            {{ $acc->daily_expected_amount ? '₹'.number_format((float) $acc->daily_expected_amount, 0) : 'Flexible' }}
                        </td>
                        <td class="text-end num-tabular">
                            <span class="fw-bold text-success">₹{{ number_format((float) $acc->total_verified_deposits, 2) }}</span>
                            @if($pendingAmt > 0)
                                <div class="small text-warning-emphasis">Pending ₹{{ number_format($pendingAmt, 0) }}</div>
                            @endif
                        </td>
                        <td class="text-end num-tabular">
                            {{ (float) $acc->target_amount > 0 ? '₹'.number_format((float) $acc->outstanding_balance, 2) : 'Open Daily' }}
                        </td>
                        <td>
                            @if($paidToday)
                                <span class="badge bg-success-subtle text-success border border-success-subtle">Paid ₹{{ number_format($todayAmt, 0) }}</span>
                            @elseif($acc->isActive())
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Waiting</span>
                            @else
                                <span class="text-muted small">—</span>
                            @endif
                            <div class="small text-muted">
                                @if($daysAgo === null) No visits yet
                                @elseif($daysAgo === 0) Today
                                @elseif($daysAgo === 1) Yesterday
                                @else {{ $daysAgo }} days ago @endif
                            </div>
                        </td>
                        <td>
                            <span class="badge {{ $acc->isActive() ? 'bg-success-subtle text-success border border-success-subtle' : ($acc->status === 'COMPLETED' ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-secondary-subtle text-secondary border') }}">
                                {{ $acc->status }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if($phoneDigits)
                                    <a href="tel:{{ $phoneDigits }}" class="btn btn-outline-secondary" title="Call"><i class="bi bi-telephone"></i></a>
                                    <a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener" class="btn btn-outline-success" title="WhatsApp"><i class="bi bi-whatsapp"></i></a>
                                @endif
                                <a href="{{ route('agent.pigmi.customers.show', $acc) }}" class="btn btn-outline-secondary" title="Passbook & Details">Ledger</a>
                                <a href="{{ route('agent.pigmi.customers.edit', $acc) }}" class="btn btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                                @if($acc->isActive())
                                    <a href="{{ route('agent.pigmi.collect', ['accountId' => $acc->id]) }}" class="btn btn-dark">Collect</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-5">
                            <i class="bi bi-people fs-2 d-block mb-2 opacity-50"></i>
                            No Pigmi customers match the current filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($customers->hasPages())
        <div class="card-footer bg-white border-top">
            {{ $customers->links() }}
        </div>
    @endif
</div>
@endsection
