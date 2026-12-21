@extends('superadmin.layouts.app')

@section('page-title', 'Agent Help & Support')

@section('content')
<style>
.modern-filter-btn {
    border-radius: 9999px;
    padding: 0.35rem 0.95rem;
    font-size: 0.85rem;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    transition: all 0.2s ease;
    text-decoration: none;
}
.modern-table-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 16px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 4px 14px -3px rgba(15, 23, 42, 0.03);
    overflow: hidden;
}
.table-row-unread {
    background-color: rgba(250, 204, 21, 0.07) !important;
}
</style>

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="page-breadcrumb mb-1">
            <span>People &amp; Organization</span>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium">Agent Help &amp; Support</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="page-title mb-0">Agent Help &amp; Support</h1>
            <span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill small fw-semibold">
                {{ $counts['total'] }} {{ \Illuminate\Support\Str::plural('Ticket', $counts['total']) }}
            </span>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        @if($counts['urgent_open'] > 0)
            <span class="badge bg-danger text-white px-3 py-1.5 rounded-pill fw-bold shadow-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-lightning-charge-fill"></i>
                <span>{{ $counts['urgent_open'] }} Urgent Active</span>
            </span>
        @endif
        @if($counts['open'] > 0)
            <span class="badge bg-warning text-dark px-3 py-1.5 rounded-pill fw-semibold d-inline-flex align-items-center gap-1">
                <i class="bi bi-envelope-open-fill"></i>
                <span>{{ $counts['open'] }} Open</span>
            </span>
        @endif
        @if($counts['unread'] > 0)
            <span class="badge bg-dark text-white px-3 py-1.5 rounded-pill fw-semibold d-inline-flex align-items-center gap-1">
                <i class="bi bi-chat-dots-fill"></i>
                <span>{{ $counts['unread'] }} Unread</span>
            </span>
        @endif
    </div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-3 mb-4 py-3 px-3.5 rounded-4 border-0 shadow-sm" role="alert">
    <i class="bi bi-check2-circle fs-5 text-success"></i>
    <div class="flex-grow-1 small fw-semibold">{{ session('success') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

{{-- Filters & Search --}}
<div class="modern-table-card mb-4">
    <div class="p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex flex-wrap gap-2">
                @php
                    $tabs = [
                        'all' => ['All', $counts['total']],
                        'open' => ['Open', $counts['open']],
                        'in_progress' => ['In Progress', $counts['in_progress']],
                        'resolved' => ['Resolved', $counts['resolved']],
                        'closed' => ['Closed', $counts['closed']],
                    ];
                @endphp
                @foreach($tabs as $key => [$label, $count])
                    <a href="{{ route('superadmin.support.index', ['status' => $key, 'priority' => $priority, 'search' => $search]) }}"
                       class="modern-filter-btn {{ $status === $key ? 'btn-dark text-white' : 'btn-outline-secondary' }}">
                        <span>{{ $label }}</span>
                        <span class="badge {{ $status === $key ? 'bg-secondary' : 'bg-light text-dark border' }}">{{ $count }}</span>
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('superadmin.support.index') }}" class="d-flex flex-wrap gap-2 align-items-center">
                <input type="hidden" name="status" value="{{ $status }}">
                <select name="priority" class="form-select form-select-sm rounded-pill" style="width: auto;">
                    <option value="all" {{ $priority === 'all' ? 'selected' : '' }}>All Priorities</option>
                    @foreach($priorities as $pKey => $pLabel)
                        <option value="{{ $pKey }}" {{ $priority === $pKey ? 'selected' : '' }}>{{ $pLabel }}</option>
                    @endforeach
                </select>
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm rounded-pill px-3"
                       placeholder="Search ticket, subject, agent..." style="min-width: 230px;">
                <button type="submit" class="btn btn-sm btn-dark rounded-pill px-3">
                    <i class="bi bi-search"></i>
                </button>
            </form>
        </div>
    </div>
</div>

{{-- Tickets Table --}}
<div class="modern-table-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-muted text-uppercase">
                    <th class="ps-4">Ticket</th>
                    <th>Agent</th>
                    <th>Subject &amp; Latest Message</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Updated</th>
                    <th class="text-end pe-4">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tickets as $ticket)
                    @php
                        $statusBadge = match($ticket->status) {
                            'open' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                            'in_progress' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                            'resolved' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                            'closed' => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
                            default => 'bg-light text-dark border',
                        };
                        $priorityBadge = match($ticket->priority) {
                            'urgent' => 'bg-danger text-white',
                            'high' => 'bg-warning text-dark',
                            'normal' => 'bg-light text-dark border',
                            default => 'bg-secondary-subtle text-secondary',
                        };
                    @endphp
                    <tr class="{{ $ticket->admin_unread_count > 0 ? 'table-row-unread' : '' }}">
                        <td class="ps-4">
                            <div class="fw-semibold font-monospace small">{{ $ticket->ticket_number }}</div>
                            <div class="text-muted" style="font-size: 0.74rem;">
                                {{ $ticket->messages_count }} {{ \Illuminate\Support\Str::plural('msg', $ticket->messages_count) }}
                                @if($ticket->admin_unread_count > 0)
                                    <span class="badge bg-danger rounded-pill ms-1">{{ $ticket->admin_unread_count }} new</span>
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold small">{{ $ticket->agent?->name ?? 'Unknown Agent' }}</div>
                            <div class="text-muted" style="font-size: 0.75rem;">
                                {{ $ticket->agent?->agent_id ?? $ticket->agent?->member_code ?? '' }}
                                @if($ticket->agent?->branch)
                                    &bull; {{ $ticket->agent->branch->name }}
                                @endif
                            </div>
                        </td>
                        <td>
                            <a href="{{ route('superadmin.support.show', $ticket) }}" class="fw-semibold text-decoration-none text-dark d-block">
                                {{ $ticket->subject }}
                            </a>
                            <div class="text-muted small">
                                <span class="badge bg-light text-dark border me-1">{{ $ticket->categoryLabel() }}</span>
                                @if($ticket->latestMessage)
                                    {{ \Illuminate\Support\Str::limit($ticket->latestMessage->message, 70) }}
                                @endif
                            </div>
                        </td>
                        <td>
                            <span class="badge rounded-pill {{ $priorityBadge }}">{{ $ticket->priorityLabel() }}</span>
                        </td>
                        <td>
                            <span class="badge rounded-pill {{ $statusBadge }}">{{ $ticket->statusLabel() }}</span>
                        </td>
                        <td class="small text-muted">
                            <div>{{ $ticket->last_reply_at?->diffForHumans() ?? $ticket->created_at->diffForHumans() }}</div>
                            <div style="font-size: 0.74rem;">
                                Last: {{ $ticket->last_reply_by_type === 'superadmin' ? 'Super Admin' : 'Agent' }}
                            </div>
                        </td>
                        <td class="text-end pe-4">
                            <a href="{{ route('superadmin.support.show', $ticket) }}" class="btn btn-sm btn-dark rounded-pill px-3">
                                <i class="bi bi-reply-fill me-1"></i> View &amp; Reply
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-life-preserver fs-1 d-block mb-2 opacity-50"></i>
                            <div class="fw-semibold">No support tickets found</div>
                            <div class="small">Agent support requests from the mobile app and web portal will appear here.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($tickets->hasPages())
        <div class="p-3 border-top bg-white">
            {{ $tickets->links() }}
        </div>
    @endif
</div>
@endsection
