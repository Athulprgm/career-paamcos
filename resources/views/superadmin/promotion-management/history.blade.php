@extends('superadmin.layouts.app')

@section('page-title', 'Promotion History & Audit Logs')

@section('content')
<div class="mb-3">
    <h1 class="h4 fw-bold text-dark mb-1">Promotion History &amp; Audit Logs</h1>
    <p class="text-muted small mb-0">Immutable versioned snapshots of promotions, rejections, reversal reviews, and policy updates.</p>
</div>

@include('superadmin.promotion-management._nav')

<div class="card border mb-4">
    <div class="card-header bg-white py-2 fw-semibold small">Historical Promotion Records</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light"><tr><th>Agent</th><th>Branch</th><th>Transition</th><th>Action / Mode</th><th>Ver.</th><th class="text-end">Achieved / Target</th><th>Approver</th><th>Date</th></tr></thead>
            <tbody>
                @forelse($histories as $h)
                <tr>
                    <td class="fw-semibold">{{ $h->agent?->name }}</td>
                    <td>{{ $h->branch?->name ?? 'Free Field' }}</td>
                    <td>{{ $h->fromRank?->name ?? '—' }} &rarr; {{ $h->toRank?->name ?? '—' }}</td>
                    <td><span class="badge bg-secondary">{{ strtoupper(str_replace('_', ' ', $h->action)) }}</span> <small class="text-muted">({{ $h->approval_mode }})</small></td>
                    <td>v{{ $h->rule_version }}</td>
                    <td class="text-end">₹{{ number_format((float) $h->achieved_weighted_amount, 2) }} / ₹{{ number_format((float) $h->required_target_amount, 2) }}</td>
                    <td>{{ $h->approver?->name ?? 'System' }}</td>
                    <td>{{ $h->created_at?->format('d M Y, h:i A') }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted py-3">No versioned promotion history records yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($histories->hasPages())<div class="card-footer bg-white py-2">{{ $histories->links() }}</div>@endif
</div>

<div class="card border">
    <div class="card-header bg-white py-2 fw-semibold small">Promotion Audit Trail</div>
    <div class="table-responsive">
        <table class="table table-sm small mb-0">
            <thead class="table-light"><tr><th>Timestamp</th><th>Event</th><th>Description</th><th>Actor</th></tr></thead>
            <tbody>
                @forelse($auditLogs as $log)
                <tr>
                    <td class="text-nowrap">{{ $log->created_at?->format('d M Y, h:i A') }}</td>
                    <td><code>{{ $log->event }}</code></td>
                    <td>{{ $log->description }}</td>
                    <td>{{ $log->user?->name ?? $log->user_name ?? 'System' }}</td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center text-muted py-3">No promotion audit log entries yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
