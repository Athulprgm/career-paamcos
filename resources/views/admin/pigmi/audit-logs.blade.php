@extends('superadmin.layouts.app')

@section('title', 'Financial Audit Logs — Collection Module')

@section('content')
<div class="container-fluid py-3">
    <h4 class="fw-bold mb-1">Collection Financial Audit Logs</h4>
    <p class="text-muted small mb-3">Immutable audit trail for Pigmi & Deposit collections, verifications, reversals, assignments, and cash settlements.</p>

    @include('admin.pigmi._nav')

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Timestamp</th>
                            <th>Event</th>
                            <th>Description</th>
                            <th class="text-end">Amount</th>
                            <th>Actor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td class="small text-muted text-nowrap">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                                <td><span class="badge bg-dark-subtle text-dark">{{ $log->event }}</span></td>
                                <td class="small">{{ $log->description }}</td>
                                <td class="text-end small fw-semibold">
                                    {{ $log->financial_amount !== null ? '₹'.number_format((float)$log->financial_amount, 2) : '—' }}
                                </td>
                                <td class="small text-muted">{{ $log->user?->name ?? $log->user_name ?? 'System' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center py-4 text-muted">No audit logs found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($logs->hasPages())
            <div class="card-footer bg-white">{{ $logs->links() }}</div>
        @endif
    </div>
</div>
@endsection
