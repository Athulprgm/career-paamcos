@extends('superadmin.layouts.app')

@section('page-title', 'Deposit Scheme Collections')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Deposit Scheme Collections</h1>
        <div class="page-breadcrumb">Pigmi Collection / Authorized RD, FD, MIS &amp; deposit accounts assigned to you</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('agent.pigmi.deposits.collect') }}" class="btn btn-dark btn-sm">
            <i class="bi bi-cash-stack me-1"></i> Collect Deposit
        </a>
        <a href="{{ route('agent.pigmi.deposit-collections.index') }}" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-journal-check me-1"></i> Deposit History
        </a>
    </div>
</div>

@include('agent.pigmi._nav')

<!-- Search & Filters -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('agent.pigmi.deposits.index') }}" class="d-flex gap-2 mb-3">
            @if($selectedSchemeId) <input type="hidden" name="scheme_id" value="{{ $selectedSchemeId }}"> @endif
            @if($selectedDueStatus !== '') <input type="hidden" name="due_status" value="{{ $selectedDueStatus }}"> @endif
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Search by customer name, mobile, customer no, or deposit no...">
                @if($search !== '')
                    <a href="{{ route('agent.pigmi.deposits.index', array_filter(['scheme_id' => $selectedSchemeId, 'due_status' => $selectedDueStatus])) }}" class="btn btn-outline-secondary">Clear</a>
                @endif
            </div>
            <button type="submit" class="btn btn-dark btn-sm text-nowrap">Search</button>
        </form>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            @if($schemes->isNotEmpty())
                <form method="GET" action="{{ route('agent.pigmi.deposits.index') }}" class="d-flex align-items-center gap-2 flex-grow-1 flex-md-grow-0" style="min-width: 220px; max-width: 340px;">
                    @if($search !== '') <input type="hidden" name="search" value="{{ $search }}"> @endif
                    @if($selectedDueStatus !== '') <input type="hidden" name="due_status" value="{{ $selectedDueStatus }}"> @endif
                    <label for="pigmiSchemeFilter" class="visually-hidden">Filter by Scheme</label>
                    <select id="pigmiSchemeFilter" name="scheme_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Schemes ({{ $schemes->count() }})</option>
                        @foreach($schemes as $scheme)
                            <option value="{{ $scheme->id }}" @selected((int) $selectedSchemeId === (int) $scheme->id)>
                                {{ $scheme->name }}
                            </option>
                        @endforeach
                    </select>
                    @if($selectedSchemeId)
                        <a href="{{ route('agent.pigmi.deposits.index', array_filter(['search' => $search, 'due_status' => $selectedDueStatus])) }}" class="btn btn-outline-secondary btn-sm text-nowrap">Clear</a>
                    @endif
                </form>
            @endif

            <div class="d-flex flex-wrap gap-1">
                <a href="{{ route('agent.pigmi.deposits.index', array_filter(['scheme_id' => $selectedSchemeId, 'search' => $search])) }}"
                   class="btn btn-sm {{ $selectedDueStatus === '' ? 'btn-success' : 'btn-outline-secondary' }}">All ({{ $counts['all'] }})</a>
                <a href="{{ route('agent.pigmi.deposits.index', array_filter(['scheme_id' => $selectedSchemeId, 'search' => $search, 'due_status' => 'due_today'])) }}"
                   class="btn btn-sm {{ $selectedDueStatus === 'due_today' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-secondary' }}">Due Today ({{ $counts['due_today'] }})</a>
                <a href="{{ route('agent.pigmi.deposits.index', array_filter(['scheme_id' => $selectedSchemeId, 'search' => $search, 'due_status' => 'overdue'])) }}"
                   class="btn btn-sm {{ $selectedDueStatus === 'overdue' ? 'btn-danger' : 'btn-outline-secondary' }}">Overdue ({{ $counts['overdue'] }})</a>
                <a href="{{ route('agent.pigmi.deposits.index', array_filter(['scheme_id' => $selectedSchemeId, 'search' => $search, 'due_status' => 'upcoming'])) }}"
                   class="btn btn-sm {{ $selectedDueStatus === 'upcoming' ? 'btn-primary' : 'btn-outline-secondary' }}">Upcoming ({{ $counts['upcoming'] }})</a>
            </div>
        </div>
    </div>
</div>

<!-- Deposit Account Cards -->
@if($deposits->isEmpty())
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5 text-muted">
            <i class="bi bi-layers fs-1 d-block mb-2 opacity-50"></i>
            <h6 class="fw-bold">No Assigned Deposit Accounts</h6>
            <div class="small">Assigned deposit accounts for your authorized schemes will appear here.</div>
        </div>
    </div>
@else
    <div class="row g-3">
        @foreach($deposits as $acc)
            @php
                $hasOverdue = (float) $acc['overdue_amount'] > 0;
                $canCollect = (bool) $acc['allows_collection'] && ((bool) $acc['is_one_time'] || (float) $acc['next_due_amount'] > 0 || $hasOverdue);
            @endphp
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100 {{ $hasOverdue ? 'border-start border-danger border-3' : '' }}">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div class="min-w-0">
                                <h6 class="fw-bold mb-0 text-truncate">{{ $acc['customer']['name'] }}</h6>
                                <div class="small text-muted">{{ $acc['scheme']['name'] }} &bull; <span class="font-monospace">{{ $acc['deposit_number'] }}</span></div>
                                <div class="small text-muted">{{ $acc['customer']['mobile'] }}</div>
                            </div>
                            <span class="badge {{ $hasOverdue ? 'bg-danger-subtle text-danger border border-danger-subtle' : ($acc['is_due_today'] ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-success-subtle text-success border border-success-subtle') }}">
                                {{ $hasOverdue ? 'OVERDUE' : ($acc['is_due_today'] ? 'DUE TODAY' : $acc['status']) }}
                            </span>
                        </div>

                        <div class="row g-2 small border-top border-bottom py-2 my-2">
                            <div class="col-4">
                                <div class="text-muted">Installment ({{ $acc['frequency'] }})</div>
                                <div class="fw-bold num-tabular">₹{{ number_format((float) $acc['installment_amount'], 2) }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">Paid / Pending</div>
                                <div class="fw-bold">{{ $acc['paid_installments_count'] }} / {{ $acc['pending_installments_count'] }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">Outstanding</div>
                                <div class="fw-bold num-tabular">₹{{ number_format((float) $acc['outstanding_balance'], 2) }}</div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="small">
                                <div>{{ $acc['next_due_date'] ? 'Next Due: '.$acc['next_due_date'] : 'No pending due date' }}</div>
                                @if($hasOverdue)
                                    <div class="text-danger fw-semibold">Overdue: ₹{{ number_format((float) $acc['overdue_amount'], 2) }}</div>
                                @endif
                            </div>
                            @if($canCollect)
                                <a href="{{ route('agent.pigmi.deposits.collect-account', $acc['deposit_id']) }}" class="btn btn-dark btn-sm fw-semibold">
                                    <i class="bi bi-cash-coin me-1"></i> Deposit Collect
                                </a>
                            @else
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Completed</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
