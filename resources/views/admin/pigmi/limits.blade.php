@extends('superadmin.layouts.app')

@section('page-title', 'Pigmi Agent Collection Limits')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Agent Collection Limits</h1>
        <div class="page-breadcrumb">Pigmi Collection / Configure Per-Transaction, Daily, Monthly &amp; Daily Txn Count Limits</div>
    </div>
    <a href="{{ route('admin.pigmi.agents') }}" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-person-badge me-1"></i> Pigmi Agents
    </a>
</div>

@include('admin.pigmi._nav')

<div class="card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold">Individual Agent Limits &amp; Live Utilization</h6>
        <span class="small text-muted">{{ $agents->count() }} configured {{ Str::plural('agent', $agents->count()) }}</span>
    </div>
    <div class="card-body p-0">
        @if($agents->isNotEmpty())
            <div class="table-responsive border-0">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Agent</th>
                            <th>Status</th>
                            <th>Per Txn Limit</th>
                            <th>Daily Collection (Used / Limit)</th>
                            <th>Monthly Collection (Used / Limit)</th>
                            <th>Daily Txns</th>
                            <th class="text-end">Configure</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($agents as $row)
                            @php
                                $agent = $row['agent'];
                                $setting = $row['setting'];
                                $usage = $row['usage'];
                            @endphp
                            <tr class="{{ (isset($selectedAgentId) && $selectedAgentId === (int) $agent->id) ? 'table-warning' : '' }}">
                                <td>
                                    <div class="fw-semibold">{{ $agent->name }}</div>
                                    <div class="small text-muted font-monospace">{{ $agent->agent_id }} &bull; {{ $setting->is_pigmi_only ? 'Pigmi Only' : 'Existing Agent' }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $setting->is_pigmi_enabled ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $setting->is_pigmi_enabled ? 'Enabled' : 'Disabled' }}
                                    </span>
                                </td>
                                <td class="num-tabular fw-semibold">
                                    {{ $setting->per_transaction_limit !== null ? '₹'.number_format((float) $setting->per_transaction_limit, 2) : 'Unlimited' }}
                                </td>
                                <td class="num-tabular small">
                                    @if($setting->daily_collection_limit !== null)
                                        <div>₹{{ number_format((float) $usage['today_used_amount'], 2) }} / <strong>₹{{ number_format((float) $setting->daily_collection_limit, 2) }}</strong></div>
                                        <div class="text-success">Remaining: ₹{{ number_format((float) $usage['remaining_daily_amount'], 2) }}</div>
                                    @else
                                        <div>₹{{ number_format((float) $usage['today_used_amount'], 2) }} / <span class="badge bg-light text-dark border">Unlimited</span></div>
                                    @endif
                                </td>
                                <td class="num-tabular small">
                                    @if($setting->monthly_collection_limit !== null)
                                        <div>₹{{ number_format((float) $usage['month_used_amount'], 2) }} / <strong>₹{{ number_format((float) $setting->monthly_collection_limit, 2) }}</strong></div>
                                        <div class="text-success">Remaining: ₹{{ number_format((float) $usage['remaining_monthly_amount'], 2) }}</div>
                                    @else
                                        <div>₹{{ number_format((float) $usage['month_used_amount'], 2) }} / <span class="badge bg-light text-dark border">Unlimited</span></div>
                                    @endif
                                </td>
                                <td class="num-tabular small">
                                    @if($setting->daily_transaction_limit !== null)
                                        {{ $usage['today_used_count'] }} / <strong>{{ $setting->daily_transaction_limit }}</strong>
                                        <div class="text-muted">{{ $usage['remaining_daily_transactions'] }} left</div>
                                    @else
                                        {{ $usage['today_used_count'] }} / <span class="badge bg-light text-dark border">Unlimited</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#limitModal{{ $agent->id }}">
                                        <i class="bi bi-sliders me-1"></i> Edit Limits
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-5 text-center text-muted">
                No Pigmi agents configured yet. Activate an existing agent or create a new collection agent first.
            </div>
        @endif
    </div>
</div>

@foreach($agents as $row)
    @php
        $agent = $row['agent'];
        $setting = $row['setting'];
        $hasAnyLimit = $setting->per_transaction_limit !== null
            || $setting->daily_collection_limit !== null
            || $setting->monthly_collection_limit !== null
            || $setting->daily_transaction_limit !== null;
    @endphp
    <div class="modal fade" id="limitModal{{ $agent->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.pigmi.limits.update', $agent) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Collection Limits — {{ $agent->name }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="is_pigmi_enabled" value="0">
                        <input class="form-check-input" type="checkbox" name="is_pigmi_enabled" id="enable{{ $agent->id }}" value="1" {{ $setting->is_pigmi_enabled ? 'checked' : '' }}>
                        <label class="form-check-label fw-semibold" for="enable{{ $agent->id }}">Enable Pigmi Collection Permission</label>
                    </div>

                    <div class="p-3 rounded border bg-light mb-3">
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="enable_limits" value="0">
                            <input class="form-check-input pigmi-limit-toggle" type="checkbox" name="enable_limits"
                                   id="enableLimits{{ $agent->id }}" value="1"
                                   data-target="#limitFields{{ $agent->id }}"
                                   data-hint="#limitOffHint{{ $agent->id }}"
                                   {{ $hasAnyLimit ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="enableLimits{{ $agent->id }}">
                                Collection Limits (ON / OFF)
                            </label>
                        </div>
                        <div id="limitOffHint{{ $agent->id }}" class="small text-muted mt-1 {{ $hasAnyLimit ? 'd-none' : '' }}">
                            Limits are <strong>OFF</strong> — agent can collect unlimited amounts.
                        </div>
                    </div>

                    <div id="limitFields{{ $agent->id }}" class="{{ $hasAnyLimit ? '' : 'd-none' }}">
                        <div class="small text-muted mb-2">Leave any individual field blank or 0 for unlimited.</div>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label">Per Transaction (₹)</label>
                                <input type="number" step="0.01" min="0" name="per_transaction_limit" value="{{ $setting->per_transaction_limit !== null ? (float) $setting->per_transaction_limit : '' }}" class="form-control" placeholder="Unlimited (optional)">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Daily Collection (₹)</label>
                                <input type="number" step="0.01" min="0" name="daily_collection_limit" value="{{ $setting->daily_collection_limit !== null ? (float) $setting->daily_collection_limit : '' }}" class="form-control" placeholder="Unlimited (optional)">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Monthly Collection (₹)</label>
                                <input type="number" step="0.01" min="0" name="monthly_collection_limit" value="{{ $setting->monthly_collection_limit !== null ? (float) $setting->monthly_collection_limit : '' }}" class="form-control" placeholder="Unlimited (optional)">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Daily Transactions</label>
                                <input type="number" min="0" name="daily_transaction_limit" value="{{ $setting->daily_transaction_limit !== null ? (int) $setting->daily_transaction_limit : '' }}" class="form-control" placeholder="Unlimited (optional)">
                            </div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" class="form-control">{{ $setting->notes }}</textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Limits</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
@endsection

@push('scripts')
<script>
document.querySelectorAll('.pigmi-limit-toggle').forEach(function(toggle) {
    toggle.addEventListener('change', function() {
        var fields = document.querySelector(this.dataset.target);
        var hint = document.querySelector(this.dataset.hint);
        if (fields) fields.classList.toggle('d-none', !this.checked);
        if (hint) hint.classList.toggle('d-none', this.checked);
    });
});
</script>
@endpush
