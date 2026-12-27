@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Collection Hub')

@section('content')
@php
    $dailyLimit = $usage['daily_collection_limit'] !== null ? max(1, (float) $usage['daily_collection_limit']) : null;
    $dailyUsed = (float) ($usage['today_used_amount'] ?? 0);
    $dailyPct = $dailyLimit !== null ? min(100, round(($dailyUsed / $dailyLimit) * 100, 1)) : 0;

    $monthlyLimit = $usage['monthly_collection_limit'] !== null ? max(1, (float) $usage['monthly_collection_limit']) : null;
    $monthlyUsed = (float) ($usage['month_used_amount'] ?? 0);
    $monthlyPct = $monthlyLimit !== null ? min(100, round(($monthlyUsed / $monthlyLimit) * 100, 1)) : 0;

    $totalActive = max(1, (int) ($kpis['active_pigmi_count'] ?? 0));
    $collectedCount = (int) ($kpis['collected_today_count'] ?? 0);
    $waitingCount = (int) ($kpis['missed_today_count'] ?? 0);
    $routePct = (int) round(($collectedCount / $totalActive) * 100);
    $notDueCount = max(0, (int) $kpis['assigned_pigmi_accounts_count'] - $collectedCount - $waitingCount);

    $qrEnabled = ! empty($qrConfig['qr_enabled']);
@endphp

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Pigmi Collection Hub</h1>
        <div class="page-breadcrumb d-flex flex-wrap align-items-center gap-2">
            <span>Agent: <strong>{{ $agent->name }}</strong> ({{ $agent->agent_id }})</span>
            <span class="text-muted">&bull; {{ $nowIst->format('D, d M Y') }}</span>
            @if($agent->isPigmiOnly())
                <span class="badge bg-dark rounded-pill">Dedicated Pigmi Collector</span>
            @else
                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Field Agent &bull; Pigmi Enabled</span>
            @endif
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if(! $agent->isPigmiOnly())
            <a href="{{ route('agent.dashboard') }}" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Agent Dashboard
            </a>
        @endif
        @if($permissions['allow_new_customer_registration'])
            <a href="{{ route('agent.pigmi.customers.create') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-person-plus me-1"></i> Add Customer
            </a>
        @endif
        <a href="{{ route('agent.pigmi.collect') }}" class="btn btn-dark btn-sm">
            <i class="bi bi-qr-code-scan me-1"></i> Collect Pigmi
        </a>
    </div>
</div>

@include('agent.pigmi._nav')

<!-- Continuous Forest-Green Hero Section (matching mobile app) -->
<div class="card border-0 shadow-sm mb-4 overflow-hidden" style="background: linear-gradient(135deg, #0E6330, #0A4D24); color: #FFFFFF; border-radius: 24px;">
    <div class="card-body p-4">
        <!-- Waiting Banner -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 mb-4" style="background: rgba(255,255,255,0.92); color: #10201A;">
            <div class="d-flex align-items-center gap-2 small fw-semibold">
                <i class="bi {{ $waitingCount > 0 ? 'bi-clock-fill text-warning' : 'bi-check-circle-fill text-success' }}"></i>
                @if($waitingCount > 0)
                    <span>{{ $waitingCount }} {{ $waitingCount === 1 ? 'customer waiting today' : 'customers waiting today' }}</span>
                @elseif($collectedCount > 0)
                    <span>Everyone's covered today. Lovely work!</span>
                @else
                    <span>Let's make today a good one!</span>
                @endif
            </div>
            @if($waitingCount > 0)
                <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'missed_today']) }}#yourCustomers" class="btn btn-sm btn-dark py-0 px-2 rounded-pill">View Waiting</a>
            @endif
        </div>

        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="text-uppercase small fw-bold" style="letter-spacing: 0.08em; color: rgba(255,255,255,0.75);">Today's Collection</span>
                    <span class="badge rounded-pill {{ $qrEnabled ? '' : 'bg-danger' }}"
                          style="{{ $qrEnabled ? 'background:#10201A;color:#C8F44D;' : '' }}">
                        {{ $qrEnabled ? 'UPI ready' : 'UPI paused' }}
                    </span>
                </div>
                <div class="display-5 fw-bold num-tabular mb-1" style="color: #FFFFFF;">
                    ₹{{ number_format((float) $kpis['today_verified_amount'], 2) }}
                </div>
                <div class="small" style="color: rgba(255,255,255,0.78);">
                    {{ $kpis['today_collections_count'] }} {{ $kpis['today_collections_count'] === 1 ? 'collection' : 'collections' }} today
                    @if($kpis['today_submitted_amount'] > 0)
                        &bull; <span class="badge" style="background: #10201A; color: #C8F44D;">₹{{ number_format((float) $kpis['today_submitted_amount'], 0) }}</span> handed in
                    @endif
                </div>
            </div>
            <div class="col-lg-5">
                <div class="d-flex align-items-center justify-content-lg-end gap-4">
                    <div class="text-center">
                        <div class="rounded-circle d-flex flex-column align-items-center justify-content-center border border-3"
                             style="width: 82px; height: 82px; border-color: #C8F44D !important; background: rgba(16,32,26,0.35);">
                            <span class="fw-bold fs-5 num-tabular">{{ $routePct }}%</span>
                            <span style="font-size: 0.68rem; color: rgba(255,255,255,0.72);">covered</span>
                        </div>
                    </div>
                    <div class="small">
                        <div class="mb-1"><span style="color: rgba(255,255,255,0.7);">Daily Limit:</span> <strong>{{ $dailyLimit !== null ? '₹'.number_format($dailyLimit, 0) : 'Unlimited' }}</strong></div>
                        <div class="mb-1"><span style="color: rgba(255,255,255,0.7);">Remaining:</span> <strong style="color: #C8F44D;">{{ $usage['remaining_daily_amount'] !== null ? '₹'.number_format((float) $usage['remaining_daily_amount'], 0) : 'Unlimited' }}</strong></div>
                        <div><span style="color: rgba(255,255,255,0.7);">Per Txn Max:</span> <strong>{{ $usage['per_transaction_limit'] !== null ? '₹'.number_format((float) $usage['per_transaction_limit'], 0) : 'Unlimited' }}</strong></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment Breakdown Row -->
        <div class="row g-2 text-center mt-4 pt-3 border-top border-light border-opacity-25">
            <div class="col-4">
                <div class="small" style="color: rgba(255,255,255,0.72);"><i class="bi bi-circle-fill me-1 text-success" style="font-size: 0.5rem;"></i>Cash</div>
                <div class="fs-5 fw-bold num-tabular">₹{{ number_format((float) $todayCashAmount, 0) }}</div>
            </div>
            <div class="col-4 border-start border-end border-light border-opacity-25">
                <div class="small" style="color: rgba(255,255,255,0.72);"><i class="bi bi-circle-fill me-1 text-white" style="font-size: 0.5rem;"></i>UPI</div>
                <div class="fs-5 fw-bold num-tabular">₹{{ number_format((float) $todayUpiAmount, 0) }}</div>
            </div>
            <div class="col-4">
                <div class="small" style="color: rgba(255,255,255,0.72);"><i class="bi bi-circle-fill me-1 text-warning" style="font-size: 0.5rem;"></i>Awaiting</div>
                <div class="fs-5 fw-bold num-tabular" style="{{ $kpis['today_pending_amount'] > 0 ? 'color: #FEF08A;' : '' }}">₹{{ number_format((float) $kpis['today_pending_amount'], 0) }}</div>
            </div>
        </div>
    </div>
</div>

<!-- Row: Your Next Stop + Quick Actions Bento -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        @if($nextStopCustomer)
            @php
                $nsCust = $nextStopCustomer->customer;
                $nsDigits = preg_replace('/\D+/', '', (string) ($nsCust?->mobile ?? ''));
                $nsWa = strlen($nsDigits) === 10 ? '91'.$nsDigits : $nsDigits;
                $nsDays = $nextStopCustomer->last_collection_date ? (int) $nextStopCustomer->last_collection_date->diffInDays(\Carbon\Carbon::today()) : null;
            @endphp
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-semibold text-success"><i class="bi bi-geo-alt-fill me-1"></i>Your next stop</span>
                            @if($otherWaitingCount > 0)
                                <span class="small text-muted">+{{ $otherWaitingCount }} more waiting</span>
                            @endif
                        </div>
                        <a href="{{ route('agent.pigmi.customers.show', $nextStopCustomer) }}" class="text-decoration-none text-dark">
                            <h4 class="fw-bold mb-1">{{ $nsCust?->name }}</h4>
                        </a>
                        <div class="small text-muted mb-1">
                            @if($nextStopCustomer->daily_expected_amount)
                                Usually saves ₹{{ number_format((float) $nextStopCustomer->daily_expected_amount, 0) }} &bull;
                            @endif
                            {{ $nsDays === null ? 'No visits yet' : ($nsDays === 1 ? 'Last visit yesterday' : "Last visit {$nsDays} days ago") }}
                        </div>
                        @if($nsCust?->address)
                            <div class="small text-secondary"><i class="bi bi-house me-1"></i>{{ $nsCust->address }}</div>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
                        @if($nsDigits)
                            <a href="tel:{{ $nsDigits }}" class="btn btn-outline-secondary btn-sm flex-fill"><i class="bi bi-telephone me-1"></i>Call</a>
                            <a href="https://wa.me/{{ $nsWa }}" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm flex-fill"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a>
                        @endif
                        <a href="{{ route('agent.pigmi.collect', ['accountId' => $nextStopCustomer->id]) }}" class="btn btn-dark btn-sm flex-fill fw-semibold">
                            <i class="bi bi-cash-coin me-1"></i>Collect Now
                        </a>
                    </div>
                </div>
            </div>
        @else
            <div class="card border-0 shadow-sm h-100" style="background: #EAF6EC;">
                <div class="card-body p-4 d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px;">
                        <i class="bi bi-check2-all fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1">You're all caught up!</h5>
                        <div class="small text-secondary">Every active Pigmi customer on your route has been visited today.</div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-6">
        <div class="row g-3 h-100">
            <div class="col-6">
                <a href="{{ route('agent.pigmi.collect') }}" class="card border-0 shadow-sm text-decoration-none h-100" style="background: linear-gradient(135deg, #E5C76B, #C8F44D); color: #10201A;">
                    <div class="card-body p-3 d-flex flex-column justify-content-between">
                        <div class="rounded-3 d-inline-flex align-items-center justify-content-center" style="width: 40px; height: 40px; background: #10201A; color: #C8F44D;">
                            <i class="bi bi-qr-code-scan fs-5"></i>
                        </div>
                        <div class="mt-3">
                            <div class="fw-bold fs-5">Collect</div>
                            <div class="small opacity-75">Cash or UPI, in seconds</div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 d-flex flex-column gap-3">
                @if($permissions['allow_new_customer_registration'])
                    <a href="{{ route('agent.pigmi.customers.create') }}" class="card border-0 shadow-sm text-decoration-none text-dark flex-fill">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi bi-person-plus-fill text-success fs-5"></i>
                                <span class="fw-bold small">Add Customer</span>
                            </div>
                            <i class="bi bi-chevron-right text-muted"></i>
                        </div>
                    </a>
                @endif
                <div class="row g-2 flex-fill">
                    <div class="col-6">
                        <a href="{{ route('agent.pigmi.history') }}" class="card border-0 shadow-sm text-decoration-none text-dark h-100">
                            <div class="card-body p-2 d-flex flex-column align-items-center justify-content-center text-center">
                                <i class="bi bi-clock-history fs-5 mb-1"></i>
                                <span class="small fw-semibold">History</span>
                            </div>
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'missed_today']) }}#yourCustomers" class="card border-0 shadow-sm text-decoration-none text-dark h-100 position-relative">
                            <div class="card-body p-2 d-flex flex-column align-items-center justify-content-center text-center">
                                <i class="bi bi-hourglass-split text-warning-emphasis fs-5 mb-1"></i>
                                <span class="small fw-semibold">Waiting</span>
                                @if($waitingCount > 0)
                                    <span class="position-absolute top-0 end-0 translate-middle-y badge rounded-pill bg-warning text-dark mt-2 me-1">{{ $waitingCount }}</span>
                                @endif
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- All Deposit Schemes Card (Unified Module) -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
                <h6 class="fw-bold mb-1"><i class="bi bi-layers-fill text-success me-2"></i>All Deposit Schemes</h6>
                <div class="small text-muted">Collect RD, FD, MIS, and other authorized deposit scheme installments</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('agent.pigmi.deposits.index') }}" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-layers me-1"></i> Accounts
                </a>
                <a href="{{ route('agent.pigmi.deposits.collect') }}" class="btn btn-dark btn-sm">
                    <i class="bi bi-cash-stack me-1"></i> Collect Deposit
                </a>
                <a href="{{ route('agent.pigmi.deposit-collections.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-journal-check me-1"></i> Deposit History
                </a>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mb-2">
            <span class="badge bg-light text-dark border px-3 py-2">Deposits: <strong>{{ $kpis['assigned_deposit_accounts_count'] }}</strong></span>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2">Due Today: <strong>{{ $kpis['today_due_collections_count'] }}</strong></span>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">Upcoming: <strong>{{ $kpis['upcoming_installments_count'] }}</strong></span>
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2">Overdue: <strong>{{ $kpis['overdue_payments_count'] }}</strong> (₹{{ number_format((float) $kpis['overdue_amount_total'], 0) }})</span>
        </div>
        @if($depositSchemeSummary->isNotEmpty())
            <div class="row g-2 mt-2 pt-3 border-top">
                @foreach($depositSchemeSummary as $sch)
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded-3 border bg-light small">
                            <div class="fw-bold text-truncate">{{ $sch['scheme_name'] }}</div>
                            <div class="text-success fw-semibold num-tabular">₹{{ number_format((float) $sch['total_amount'], 0) }} <span class="text-muted fw-normal">({{ $sch['count'] }})</span></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<!-- Route Progress & Monthly Overview Bento -->
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-0">How your day is going</h6>
                        <div class="small text-muted">
                            @if($kpis['active_pigmi_count'] === 0) Add customers to plan your day
                            @elseif($collectedCount === 0) Your first visit sets the tone
                            @elseif($waitingCount === 0) All {{ $collectedCount }} visits done. Brilliant!
                            @else {{ $collectedCount }} visited, {{ $waitingCount }} left! @endif
                        </div>
                    </div>
                    <span class="fs-3 fw-bold num-tabular">{{ $routePct }}%</span>
                </div>
                <div class="progress mb-3" style="height: 12px; border-radius: 999px;">
                    <div class="progress-bar bg-dark" style="width: {{ round(($collectedCount / max(1, (int) $kpis['assigned_pigmi_accounts_count'])) * 100, 1) }}%"></div>
                    <div class="progress-bar bg-warning" style="width: {{ round(($waitingCount / max(1, (int) $kpis['assigned_pigmi_accounts_count'])) * 100, 1) }}%"></div>
                </div>
                <div class="d-flex flex-wrap gap-3 small">
                    <span><i class="bi bi-square-fill text-dark me-1"></i>Paid <strong>{{ $collectedCount }}</strong></span>
                    <span><i class="bi bi-square-fill text-warning me-1"></i>Waiting <strong>{{ $waitingCount }}</strong></span>
                    <span><i class="bi bi-square-fill text-secondary opacity-25 me-1"></i>Not due <strong>{{ $notDueCount }}</strong></span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="row g-3 h-100">
            <div class="col-6 col-md-4">
                <div class="card border-0 shadow-sm h-100" style="background: #0E6330; color: #fff;">
                    <div class="card-body p-3">
                        <div class="small opacity-75">Saved This Month</div>
                        <div class="fs-4 fw-bold num-tabular mt-1">₹{{ number_format((float) $kpis['monthly_verified_amount'], 0) }}</div>
                        <div class="small opacity-75 mt-1">Cash ₹{{ number_format((float) $kpis['monthly_cash_amount'], 0) }} &bull; UPI ₹{{ number_format((float) $kpis['monthly_upi_amount'], 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3">
                        <div class="small text-muted">Being Checked</div>
                        <div class="fs-4 fw-bold num-tabular text-warning-emphasis mt-1">₹{{ number_format((float) $kpis['pending_amount'], 0) }}</div>
                        <div class="small text-muted mt-1">{{ $kpis['pending_count'] }} awaiting approval</div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3">
                        <div class="small text-muted">Saved Overall</div>
                        <div class="fs-4 fw-bold num-tabular text-success mt-1">₹{{ number_format((float) $kpis['verified_amount'], 0) }}</div>
                        <div class="small text-muted mt-1">{{ $kpis['verified_count'] }} verified &bull; {{ $kpis['rejected_count'] }} rejected</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Collection Limits Card -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Your Collection Limits</h6>
        <span class="small text-muted">{{ $hasAnyLimit ? 'Updated in real time' : 'No collection caps configured' }}</span>
    </div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-6 col-md-3">
                <div class="text-muted">Per Transaction Max</div>
                <div class="fs-5 fw-bold num-tabular">{{ $usage['per_transaction_limit'] !== null ? '₹'.number_format((float) $usage['per_transaction_limit'], 0) : 'Unlimited' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Daily Limit Remaining</div>
                <div class="fs-5 fw-bold num-tabular text-primary">{{ $usage['remaining_daily_amount'] !== null ? '₹'.number_format((float) $usage['remaining_daily_amount'], 0) : 'Unlimited' }}</div>
                @if($dailyLimit !== null)
                    <div class="progress mt-1" style="height: 5px;"><div class="progress-bar bg-primary" style="width: {{ $dailyPct }}%;"></div></div>
                @endif
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Monthly Limit Remaining</div>
                <div class="fs-5 fw-bold num-tabular text-success">{{ $usage['remaining_monthly_amount'] !== null ? '₹'.number_format((float) $usage['remaining_monthly_amount'], 0) : 'Unlimited' }}</div>
                @if($monthlyLimit !== null)
                    <div class="progress mt-1" style="height: 5px;"><div class="progress-bar bg-success" style="width: {{ $monthlyPct }}%;"></div></div>
                @endif
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Daily Transactions Left</div>
                <div class="fs-5 fw-bold num-tabular">{{ $usage['remaining_daily_transactions'] !== null ? $usage['remaining_daily_transactions'].' / '.$usage['daily_transaction_limit'] : 'Unlimited' }}</div>
            </div>
        </div>
    </div>
</div>

<!-- Your Customers & Recent Collections -->
<div class="row g-4" id="yourCustomers">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h6 class="mb-0 fw-bold">Your Customers ({{ $customers->count() }})</h6>
                    <div class="d-flex gap-2 align-items-center">
                        <div class="btn-group btn-group-sm">
                            <a href="{{ route('agent.pigmi.dashboard', ['search' => request('search')]) }}#yourCustomers"
                               class="btn {{ $filter === '' ? 'btn-dark' : 'btn-outline-secondary' }}">All</a>
                            <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'missed_today', 'search' => request('search')]) }}#yourCustomers"
                               class="btn {{ $filter === 'missed_today' ? 'btn-dark' : 'btn-outline-secondary' }}">Waiting</a>
                            <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'collected_today', 'search' => request('search')]) }}#yourCustomers"
                               class="btn {{ $filter === 'collected_today' ? 'btn-dark' : 'btn-outline-secondary' }}">Paid Today</a>
                            <a href="{{ route('agent.pigmi.dashboard', ['filter' => 'completed', 'search' => request('search')]) }}#yourCustomers"
                               class="btn {{ $filter === 'completed' ? 'btn-dark' : 'btn-outline-secondary' }}">Completed</a>
                        </div>
                        <a href="{{ route('agent.pigmi.customers.index') }}" class="btn btn-link btn-sm p-0 text-decoration-none">View All &rarr;</a>
                    </div>
                </div>
                <form method="GET" action="{{ route('agent.pigmi.dashboard') }}#yourCustomers" class="d-flex gap-2">
                    @if($filter !== '') <input type="hidden" name="filter" value="{{ $filter }}"> @endif
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search customer name, mobile, or Pigmi A/C...">
                    <button type="submit" class="btn btn-outline-dark btn-sm">Search</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Customer</th>
                            <th>Pigmi A/C</th>
                            <th class="text-end">Daily</th>
                            <th class="text-end">Verified</th>
                            <th>Today</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $acc)
                            @php
                                $todayAmt = (float) ($todayCollectedByAccount[$acc->id] ?? 0);
                                $paidToday = $todayAmt > 0 || ($acc->last_collection_date?->isToday() ?? false);
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('agent.pigmi.customers.show', $acc) }}" class="fw-semibold text-decoration-none text-dark">{{ $acc->customer?->name }}</a>
                                    <div class="small text-muted">{{ $acc->customer?->mobile }}</div>
                                </td>
                                <td class="small font-monospace">{{ $acc->pigmi_account_number }}</td>
                                <td class="text-end num-tabular">{{ $acc->daily_expected_amount ? '₹'.number_format((float) $acc->daily_expected_amount, 0) : '—' }}</td>
                                <td class="text-end num-tabular fw-semibold">₹{{ number_format((float) $acc->total_verified_deposits, 2) }}</td>
                                <td>
                                    @if($paidToday)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">₹{{ number_format($todayAmt, 0) }}</span>
                                    @else
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Waiting</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('agent.pigmi.customers.show', $acc) }}" class="btn btn-outline-secondary btn-sm py-0 px-2">Ledger</a>
                                    @if($acc->isActive())
                                        <a href="{{ route('agent.pigmi.collect', ['accountId' => $acc->id]) }}" class="btn btn-dark btn-sm py-0 px-2">Collect</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No Pigmi customers found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Recent Collections</h6>
                <a href="{{ route('agent.pigmi.history') }}" class="btn btn-outline-dark btn-sm">Full History</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Collection #</th>
                            <th>Customer</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentCollections as $col)
                            @php
                                $statusClass = match($col->status) {
                                    'VERIFIED' => 'bg-success-subtle text-success border border-success-subtle',
                                    'REJECTED' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                    'REVERSED' => 'bg-secondary-subtle text-secondary border',
                                    default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('agent.pigmi.collections.show', $col) }}" class="small fw-semibold font-monospace text-decoration-none">{{ $col->collection_number }}</a>
                                    <div class="small text-muted">{{ $col->collection_date?->format('d M Y') }} &bull; {{ $col->payment_method === 'CASH' ? 'Cash' : 'UPI' }}</div>
                                </td>
                                <td class="small">{{ $col->customer?->name }}</td>
                                <td class="text-end fw-semibold num-tabular">₹{{ number_format((float) $col->amount, 2) }}</td>
                                <td><span class="badge {{ $statusClass }}">{{ $col->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">No collections recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
