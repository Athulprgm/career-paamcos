@extends('superadmin.layouts.app')

@section('page-title', 'Support Ticket ' . $ticket->ticket_number)

@section('content')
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

<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="page-breadcrumb mb-1">
            <a href="{{ route('superadmin.support.index') }}" class="text-decoration-none text-muted">Agent Help &amp; Support</a>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium font-monospace">{{ $ticket->ticket_number }}</span>
        </div>
        <h1 class="page-title mb-1">{{ $ticket->subject }}</h1>
        <div class="d-flex flex-wrap align-items-center gap-2 small">
            <span class="badge rounded-pill {{ $statusBadge }}">{{ $ticket->statusLabel() }}</span>
            <span class="badge rounded-pill {{ $priorityBadge }}">{{ $ticket->priorityLabel() }} Priority</span>
            <span class="badge bg-light text-dark border rounded-pill">{{ $ticket->categoryLabel() }}</span>
            <span class="text-muted">Opened {{ $ticket->created_at->format('d M Y, h:i A') }}</span>
        </div>
    </div>
    <a href="{{ route('superadmin.support.index') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3">
        <i class="bi bi-arrow-left me-1"></i> Back to All Tickets
    </a>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-4 rounded-4 border-0 shadow-sm" role="alert">
    <i class="bi bi-check2-circle fs-5"></i>
    <div class="small fw-semibold flex-grow-1">{{ session('success') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show mb-4 rounded-4 border-0 shadow-sm" role="alert">
    <ul class="mb-0 small">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<div class="row g-4">
    {{-- Conversation & Reply Box --}}
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-header bg-white border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
                <div class="fw-semibold">
                    <i class="bi bi-chat-dots me-2"></i>Conversation Thread ({{ $ticket->messages->count() }})
                </div>
                <span class="small text-muted">Replies notify the agent in app &amp; web</span>
            </div>
            <div class="card-body p-4 d-flex flex-column gap-3" style="background: var(--surface-subtle); max-height: 540px; overflow-y: auto;">
                @foreach($ticket->messages as $msg)
                    @php $isAdmin = $msg->isFromSuperAdmin(); @endphp
                    <div class="d-flex {{ $isAdmin ? 'justify-content-end' : 'justify-content-start' }}">
                        <div class="p-3 rounded-4 shadow-sm {{ $isAdmin ? 'bg-dark text-white' : 'bg-white border' }}" style="max-width: 82%; min-width: 240px;">
                            <div class="d-flex justify-content-between align-items-center gap-3 mb-1">
                                <span class="fw-semibold small">
                                    @if($isAdmin)
                                        <i class="bi bi-shield-check text-warning me-1"></i>{{ $msg->sender_name }}
                                        <span class="badge bg-secondary ms-1" style="font-size: 0.65rem;">Super Admin</span>
                                    @else
                                        <i class="bi bi-person-badge text-primary me-1"></i>{{ $msg->sender_name }}
                                        <span class="badge bg-light text-dark border ms-1" style="font-size: 0.65rem;">Agent</span>
                                    @endif
                                </span>
                                <span class="{{ $isAdmin ? 'text-white-50' : 'text-muted' }}" style="font-size: 0.72rem;">
                                    {{ $msg->created_at->format('d M Y, h:i A') }}
                                </span>
                            </div>
                            <div class="small" style="white-space: pre-wrap;">{{ $msg->message }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="card-footer bg-white border-top p-4">
                <form method="POST" action="{{ route('superadmin.support.reply', $ticket) }}">
                    @csrf
                    <div class="mb-3">
                        <label for="admin_reply_message" class="form-label small fw-semibold">Reply to Agent <span class="text-danger">*</span></label>
                        <textarea id="admin_reply_message" name="message" rows="4" class="form-control" required maxlength="3000"
                                  placeholder="Type your response to {{ $ticket->agent?->name ?? 'the agent' }}...">{{ old('message') }}</textarea>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <label for="reply_status" class="small text-muted mb-0">Set status after reply:</label>
                            <select id="reply_status" name="status" class="form-select form-select-sm rounded-pill" style="width: auto;">
                                <option value="">Keep / In Progress</option>
                                @foreach($statuses as $sKey => $sLabel)
                                    <option value="{{ $sKey }}" {{ old('status') === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-dark rounded-pill px-4">
                            <i class="bi bi-send-fill me-1"></i> Send Reply
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Agent & Ticket Metadata Sidebar --}}
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white border-bottom px-4 py-3 fw-semibold">
                <i class="bi bi-person-vcard me-2"></i>Agent Details
            </div>
            <div class="card-body p-4 small">
                @if($ticket->agent)
                    <div class="fw-bold fs-6 mb-1">{{ $ticket->agent->name }}</div>
                    <div class="text-muted font-monospace mb-3">{{ $ticket->agent->agent_id ?? $ticket->agent->member_code }}</div>
                    <div class="d-flex justify-content-between py-1.5 border-bottom">
                        <span class="text-muted">Phone</span>
                        <span class="fw-medium">{{ $ticket->agent->phone ?: '—' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1.5 border-bottom">
                        <span class="text-muted">Email</span>
                        <span class="fw-medium">{{ $ticket->agent->email ?: '—' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1.5 border-bottom">
                        <span class="text-muted">Branch</span>
                        <span class="fw-medium">{{ $ticket->agent->branch?->name ?? '—' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1.5">
                        <span class="text-muted">Rank</span>
                        <span class="fw-medium">{{ $ticket->agent->rank?->name ?? '—' }}</span>
                    </div>
                @else
                    <div class="text-muted">Agent record unavailable.</div>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white border-bottom px-4 py-3 fw-semibold">
                <i class="bi bi-sliders me-2"></i>Update Ticket Status
            </div>
            <div class="card-body p-4">
                <form method="POST" action="{{ route('superadmin.support.status', $ticket) }}">
                    @csrf
                    @method('PATCH')
                    <div class="mb-3">
                        <label for="ticket_status_select" class="form-label small fw-semibold">Status</label>
                        <select id="ticket_status_select" name="status" class="form-select">
                            @foreach($statuses as $sKey => $sLabel)
                                <option value="{{ $sKey }}" {{ $ticket->status === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-outline-dark w-100 rounded-pill">
                        Update Status
                    </button>
                </form>

                @if($ticket->resolved_at)
                    <div class="mt-3 pt-3 border-top small text-muted">
                        Resolved {{ $ticket->resolved_at->format('d M Y, h:i A') }}
                        @if($ticket->resolver)
                            by {{ $ticket->resolver->name }}
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
