@extends('superadmin.layouts.app')

@section('page-title', 'Scheme Weightages & Overrides')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h4 fw-bold text-dark mb-1">Promotion Weightages &amp; Rank Overrides</h1>
        <p class="text-muted small mb-0">
            Configure standard FD/RD weightages and rank-specific overrides (such as Deputy Director, Rank 12). Creating a new rule bumps its version without altering finalized historical credits.
        </p>
    </div>
</div>

@include('superadmin.promotion-management._nav')

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
    <i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}
    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
</div>
@endif
@if($errors->any())
<div class="alert alert-danger py-2 small"><ul class="mb-0">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul></div>
@endif

<div class="card border mb-4">
    <div class="card-header bg-white py-2 fw-semibold small">Add New Versioned Weightage / Rank Override</div>
    <div class="card-body">
        <form method="POST" action="{{ route('superadmin.promotion-management.weightages.store') }}" class="row g-3">
            @csrf
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Target Rank Scope</label>
                <select name="target_rank_id" class="form-select form-select-sm">
                    <option value="">Standard (All Ranks)</option>
                    @foreach($ranks as $rank)
                        <option value="{{ $rank->id }}">Rank {{ $rank->level ?? $rank->sort_order }} — {{ $rank->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Specific Scheme (Optional)</label>
                <select name="deposit_scheme_id" class="form-select form-select-sm">
                    <option value="">Apply by Type + Tenure</option>
                    @foreach($schemes as $scheme)
                        <option value="{{ $scheme->id }}">{{ $scheme->code }} — {{ $scheme->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold">Scheme Type</label>
                <select name="scheme_type" class="form-select form-select-sm" required>
                    <option value="FD">FD</option>
                    <option value="RD">RD</option>
                    <option value="DD">DD</option>
                    <option value="MIS">MIS</option>
                    <option value="OTHER">OTHER</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Years</label>
                <input type="number" name="tenure_years" class="form-control form-control-sm" min="0" max="50" placeholder="1..7">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Weight %</label>
                <input type="number" step="0.01" name="weightage_percentage" class="form-control form-control-sm" min="0" max="200" required placeholder="40">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold">Effective From</label>
                <input type="date" name="effective_from" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold">Audit Note</label>
                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Reason for change...">
            </div>
            <div class="col-12 col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary btn-sm w-100">Save Version</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card border h-100">
            <div class="card-header bg-white py-2 fw-semibold small">Rank-Specific Overrides (Deputy Director / Rank 12)</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Rank</th><th>Scheme / Tenure</th><th class="text-end">Weight</th><th>Ver.</th><th>Effective</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse($rankOverrides as $w)
                        <tr>
                            <td>{{ $w->targetRank?->name }} (R{{ $w->targetRank?->level ?? $w->targetRank?->sort_order }})</td>
                            <td>{{ $w->depositScheme ? $w->depositScheme->code : "{$w->scheme_type} {$w->tenure_years}Y" }}</td>
                            <td class="text-end fw-semibold">{{ number_format((float) $w->weightage_percentage, 2) }}%</td>
                            <td>v{{ $w->rule_version }}</td>
                            <td>{{ $w->effective_from?->format('d M Y') ?? '—' }}</td>
                            <td><span class="badge {{ $w->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $w->is_active ? 'Active' : 'Archived' }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">No rank-specific overrides configured.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border h-100">
            <div class="card-header bg-white py-2 fw-semibold small">Standard Weightages (All Ranks)</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Scheme / Tenure</th><th class="text-end">Weight</th><th>Ver.</th><th>Effective</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse($standardWeightages as $w)
                        <tr>
                            <td>{{ $w->depositScheme ? $w->depositScheme->code.' — '.$w->depositScheme->name : "{$w->scheme_type} {$w->tenure_years}Y (Default)" }}</td>
                            <td class="text-end fw-semibold">{{ number_format((float) $w->weightage_percentage, 2) }}%</td>
                            <td>v{{ $w->rule_version }}</td>
                            <td>{{ $w->effective_from?->format('d M Y') ?? '—' }}</td>
                            <td><span class="badge {{ $w->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $w->is_active ? 'Active' : 'Archived' }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">No standard weightages configured.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card border">
    <div class="card-header bg-white py-2 fw-semibold small">Active Deposit Schemes Coverage (Configured vs Unconfigured)</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Code</th><th>Scheme Name</th><th>Type</th><th>Tenure</th><th class="text-end">Standard Weight</th><th>Status</th></tr>
            </thead>
            <tbody>
                @foreach($schemeCoverage as $item)
                <tr>
                    <td class="fw-semibold">{{ $item['scheme']->code }}</td>
                    <td>{{ $item['scheme']->name }}</td>
                    <td>{{ $item['type'] }}</td>
                    <td>{{ $item['scheme']->tenure }} {{ $item['scheme']->tenure_unit }}</td>
                    <td class="text-end fw-semibold">
                        {{ $item['is_configured'] ? number_format((float) $item['weightage']->weightage_percentage, 2).'%' : '—' }}
                    </td>
                    <td>
                        @if($item['is_configured'])
                            <span class="badge bg-success">Configured</span>
                        @else
                            <span class="badge bg-warning text-dark">Unconfigured (0% until set)</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
