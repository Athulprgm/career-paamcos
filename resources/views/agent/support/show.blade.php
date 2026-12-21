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
            <a href="{{ route('agent.support.index') }}" class="text-decoration-none text-muted">Help &amp; Support</a>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium font-monospace">{{ $ticket->ticket_number }}</span>
        </div>
        <h1 class="page-title mb-1">{{ $ticket->subject }}</h1>
        <div class="d-flex flex-wrap align-items-center gap-2 small">
            <span class="badge rounded-pill {{ $statusBadge }}">{{ $ticket->statusLabel() }}</span>
            <span class="badge rounded-pill {{ $priorityBadge }}">{{ $ticket->priorityLabel() }} Priority</span>
            <span class="badge bg-light text-dark border rounded-pill">{{ $ticket->categoryLabel() }}</span>
            <span class="text-muted">Created {{ $ticket->created_at->format('d M Y, h:i A') }}</span>
        </div>
    </div>
    <a href="{{ route('agent.support.index') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3">
        <i class="bi bi-arrow-left me-1"></i> Back to Tickets
    </a>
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
    <ul class="mb-0 small">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-white border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
        <div class="fw-semibold">
            <i class="bi bi-chat-left-text me-2"></i>Conversation ({{ $ticket->messages->count() }})
        </div>
        <span class="small text-muted">Super Admin Support Thread</span>
    </div>
    <div class="card-body p-4 d-flex flex-column gap-3" style="background: #f8fafc;">
        @foreach($ticket->messages as $msg)
            @php $isAdmin = $msg->isFromSuperAdmin(); @endphp
            <div class="d-flex {{ $isAdmin ? 'justify-content-start' : 'justify-content-end' }}">
                <div class="p-3 rounded-4 shadow-sm {{ $isAdmin ? 'bg-white border' : 'bg-dark text-white' }}" style="max-width: 78%; min-width: 240px;">
                    <div class="d-flex justify-content-between align-items-center gap-3 mb-1">
                        <span class="fw-semibold small">
                            @if($isAdmin)
                                <i class="bi bi-shield-check text-success me-1"></i>{{ $msg->sender_name }}
                                <span class="badge bg-success-subtle text-success-emphasis ms-1" style="font-size: 0.65rem;">Super Admin</span>
                            @else
                                You ({{ $msg->sender_name }})
                            @endif
                        </span>
                        <span class="{{ $isAdmin ? 'text-muted' : 'text-white-50' }}" style="font-size: 0.72rem;">
                            {{ $msg->created_at->format('d M Y, h:i A') }}
                        </span>
                    </div>
                    <div class="small" style="white-space: pre-wrap;">{{ $msg->message }}</div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="card-footer bg-white border-top p-4">
        <form method="POST" action="{{ route('agent.support.reply', $ticket) }}">
            @csrf
            <label for="reply_message" class="form-label small fw-semibold">
                Send a Reply
                @if(in_array($ticket->status, ['resolved', 'closed'], true))
                    <span class="text-muted fw-normal">(Replying will reopen this ticket)</span>
                @endif
            </label>
            <textarea id="reply_message" name="message" rows="3" class="form-control mb-3" required maxlength="3000"
                      placeholder="Write your reply to Super Admin support...">{{ old('message') }}</textarea>
            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-dark rounded-pill px-4">
                    <i class="bi bi-send me-1"></i> Send Reply
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
