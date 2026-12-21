@extends('superadmin.layouts.app')

@section('page-title', 'Help & Support')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="page-breadcrumb mb-1">
            <span>Account</span>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium">Help &amp; Support</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="page-title mb-0">Help &amp; Support</h1>
            <span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill small fw-semibold">
                {{ $counts['total'] }} {{ \Illuminate\Support\Str::plural('Ticket', $counts['total']) }}
            </span>
        </div>
    </div>
    <button type="button" class="btn btn-dark rounded-pill px-4 d-inline-flex align-items-center gap-2"
            data-bs-toggle="modal" data-bs-target="#newSupportTicketModal">
        <i class="bi bi-plus-circle"></i>
        <span>New Support Ticket</span>
    </button>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-4 rounded-4 border-0 shadow-sm" role="alert">
    <i class="bi bi-check-circle-fill fs-5"></i>
    <div class="small fw-semibold flex-grow-1">{{ session('success') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show mb-4 rounded-4 border-0 shadow-sm" role="alert">
    <div class="fw-semibold small mb-1">Please fix the following errors:</div>
    <ul class="mb-0 small">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

{{-- Summary Cards --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon black"><i class="bi bi-life-preserver"></i></div>
            <div class="min-w-0">
                <div class="stat-value num-tabular">{{ $counts['total'] }}</div>
                <div class="stat-label text-truncate">Total Tickets</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon dark"><i class="bi bi-envelope-open"></i></div>
            <div class="min-w-0">
                <div class="stat-value num-tabular">{{ $counts['open'] + $counts['in_progress'] }}</div>
                <div class="stat-label text-truncate">Active</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon emerald"><i class="bi bi-check2-circle"></i></div>
            <div class="min-w-0">
                <div class="stat-value num-tabular">{{ $counts['resolved'] + $counts['closed'] }}</div>
                <div class="stat-label text-truncate">Resolved / Closed</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon black"><i class="bi bi-chat-dots-fill"></i></div>
            <div class="min-w-0">
                <div class="stat-value num-tabular">{{ $counts['unread'] }}</div>
                <div class="stat-label text-truncate">Unread Replies</div>
            </div>
        </div>
    </div>
</div>

{{-- Filters & Search --}}
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3">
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
                    <a href="{{ route('agent.support.index', ['status' => $key, 'search' => $search]) }}"
                       class="btn btn-sm rounded-pill px-3 {{ $status === $key ? 'btn-dark' : 'btn-outline-secondary' }}">
                        {{ $label }}
                        <span class="badge ms-1 {{ $status === $key ? 'bg-secondary' : 'bg-light text-dark border' }}">{{ $count }}</span>
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('agent.support.index') }}" class="d-flex gap-2">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm rounded-pill px-3"
                       placeholder="Search ticket # or subject..." style="min-width: 220px;">
                <button type="submit" class="btn btn-sm btn-outline-dark rounded-pill px-3">
                    <i class="bi bi-search"></i>
                </button>
            </form>
        </div>
    </div>
</div>

{{-- Tickets List --}}
<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-muted text-uppercase">
                    <th class="ps-4">Ticket</th>
                    <th>Subject &amp; Category</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Last Activity</th>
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
                    <tr>
                        <td class="ps-4">
                            <div class="fw-semibold font-monospace small">{{ $ticket->ticket_number }}</div>
                            <div class="text-muted" style="font-size: 0.75rem;">
                                {{ $ticket->messages_count }} {{ \Illuminate\Support\Str::plural('message', $ticket->messages_count) }}
                            </div>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <a href="{{ route('agent.support.show', $ticket) }}" class="fw-semibold text-decoration-none text-dark">
                                    {{ $ticket->subject }}
                                </a>
                                @if($ticket->agent_unread_count > 0)
                                    <span class="badge bg-danger rounded-pill" style="font-size: 0.68rem;">
                                        {{ $ticket->agent_unread_count }} new
                                    </span>
                                @endif
                            </div>
                            <div class="text-muted small">
                                <span class="badge bg-light text-dark border me-1">{{ $ticket->categoryLabel() }}</span>
                                @if($ticket->latestMessage)
                                    {{ \Illuminate\Support\Str::limit($ticket->latestMessage->message, 75) }}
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
                                Last: {{ $ticket->last_reply_by_type === 'superadmin' ? 'Super Admin' : 'You' }}
                            </div>
                        </td>
                        <td class="text-end pe-4">
                            <a href="{{ route('agent.support.show', $ticket) }}" class="btn btn-sm btn-outline-dark rounded-pill px-3">
                                View &amp; Reply
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="bi bi-chat-square-text fs-1 d-block mb-2 opacity-50"></i>
                            <div class="fw-semibold mb-1">No support tickets yet</div>
                            <div class="small mb-3">Have a question about commissions, leads, Pigmi, or your account? Reach out to Super Admin support.</div>
                            <button type="button" class="btn btn-dark btn-sm rounded-pill px-4"
                                    data-bs-toggle="modal" data-bs-target="#newSupportTicketModal">
                                <i class="bi bi-plus-circle me-1"></i> Create Support Ticket
                            </button>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($tickets->hasPages())
        <div class="card-footer bg-white border-top py-3 px-4">
            {{ $tickets->links() }}
        </div>
    @endif
</div>

{{-- Create Ticket Modal --}}
<div class="modal fade" id="newSupportTicketModal" tabindex="-1" aria-labelledby="newSupportTicketModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 rounded-4 shadow">
            <form method="POST" action="{{ route('agent.support.store') }}">
                @csrf
                <div class="modal-header border-bottom px-4 py-3">
                    <h5 class="modal-title fw-bold" id="newSupportTicketModalLabel">
                        <i class="bi bi-life-preserver me-2"></i>Create Support Ticket
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="support_subject" class="form-label small fw-semibold">Subject <span class="text-danger">*</span></label>
                        <input type="text" id="support_subject" name="subject" class="form-control" required maxlength="180"
                               value="{{ old('subject') }}" placeholder="Briefly describe your issue or question">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="support_category" class="form-label small fw-semibold">Category <span class="text-danger">*</span></label>
                            <select id="support_category" name="category" class="form-select" required>
                                @foreach($categories as $key => $label)
                                    <option value="{{ $key }}" {{ old('category', 'general') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="support_priority" class="form-label small fw-semibold">Priority <span class="text-danger">*</span></label>
                            <select id="support_priority" name="priority" class="form-select" required>
                                @foreach($priorities as $key => $label)
                                    <option value="{{ $key }}" {{ old('priority', 'normal') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="mb-0">
                        <label for="support_message" class="form-label small fw-semibold">Message <span class="text-danger">*</span></label>
                        <textarea id="support_message" name="message" rows="5" class="form-control" required maxlength="3000"
                                  placeholder="Provide details so Super Admin can assist you quickly...">{{ old('message') }}</textarea>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark rounded-pill px-4">
                        <i class="bi bi-send me-1"></i> Submit Ticket
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
