@extends('superadmin.layouts.app')

@section('page-title', 'Agent Profile Change Requests')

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

.table-row-urgent {
    background-color: rgba(239, 68, 68, 0.03) !important;
}

.table-row-urgent:hover {
    background-color: rgba(239, 68, 68, 0.06) !important;
}
</style>

{{-- ── 1. Page Header ──────────────────────────────────────────────────────── --}}
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="page-breadcrumb mb-1">
            <span>People & Organization</span>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium">Agent Requests</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="page-title mb-0">Agent Profile Change Requests</h1>
            <span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill small fw-semibold">
                {{ $counts['total'] }} {{ Str::plural('Submission', $counts['total']) }}
            </span>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        @if($counts['urgent'] > 0)
            <span class="badge bg-danger text-white px-3 py-1.5 rounded-pill fw-bold shadow-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-lightning-charge-fill"></i>
                <span>{{ $counts['urgent'] }} Urgent Pending</span>
            </span>
        @endif
        @if($counts['pending'] > 0)
            <span class="badge bg-warning text-dark px-3 py-1.5 rounded-pill fw-semibold d-inline-flex align-items-center gap-1">
                <i class="bi bi-hourglass-split"></i>
                <span>{{ $counts['pending'] }} Pending Review</span>
            </span>
        @endif
    </div>
</div>

{{-- ── 2. Alerts ────────────────────────────────────────────────────────── --}}
@if(session('success'))
<div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-3 mb-4 py-3 px-3.5 rounded-4 border-0 shadow-sm"
     style="background: var(--status-active-bg); border-left: 4px solid var(--color-accent) !important; color: var(--status-active-text);" role="alert">
    <div class="rounded-circle d-flex align-items-center justify-content-center text-success bg-success-subtle flex-shrink-0" style="width: 32px; height: 32px;">
        <i class="bi bi-check2-circle fs-5"></i>
    </div>
    <div class="flex-grow-1 small fw-semibold">{{ session('success') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-3 mb-4 py-3 px-3.5 rounded-4 border-0 shadow-sm"
     style="background: #FEF2F2; border-left: 4px solid #EF4444 !important; color: #991B1B;" role="alert">
    <div class="rounded-circle d-flex align-items-center justify-content-center text-danger bg-danger-subtle flex-shrink-0" style="width: 32px; height: 32px;">
        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
    </div>
    <div class="flex-grow-1 small fw-semibold">{{ session('error') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

{{-- ── 3. Filters & Search Toolbar ───────────────────────────────────────── --}}
<div class="modern-table-card mb-4">
    <div class="p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <!-- Filter Pills -->
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('superadmin.agent-requests.index', ['status' => 'all', 'search' => $search]) }}"
                   class="modern-filter-btn {{ $status === 'all' ? 'btn-dark text-white' : 'btn-outline-secondary' }}">
                    <span>All</span>
                    <span class="badge {{ $status === 'all' ? 'bg-secondary' : 'bg-light text-dark border' }}">{{ $counts['total'] }}</span>
                </a>
                <a href="{{ route('superadmin.agent-requests.index', ['status' => 'pending', 'search' => $search]) }}"
                   class="modern-filter-btn {{ $status === 'pending' ? 'btn-warning text-dark fw-bold' : 'btn-outline-warning text-dark' }}">
                    <i class="bi bi-hourglass-split"></i>
                    <span>Pending</span>
                    <span class="badge {{ $status === 'pending' ? 'bg-dark text-white' : 'bg-warning-subtle text-warning-emphasis' }}">{{ $counts['pending'] }}</span>
                </a>
                <a href="{{ route('superadmin.agent-requests.index', ['status' => 'urgent', 'search' => $search]) }}"
                   class="modern-filter-btn {{ $status === 'urgent' ? 'btn-danger text-white fw-bold' : 'btn-outline-danger' }}">
                    <i class="bi bi-lightning-charge-fill"></i>
                    <span>Urgent</span>
                    <span class="badge {{ $status === 'urgent' ? 'bg-white text-danger' : 'bg-danger-subtle text-danger' }}">{{ $counts['urgent'] }}</span>
                </a>
                <a href="{{ route('superadmin.agent-requests.index', ['status' => 'approved', 'search' => $search]) }}"
                   class="modern-filter-btn {{ $status === 'approved' ? 'btn-success text-white' : 'btn-outline-success' }}">
                    <i class="bi bi-check2-circle"></i>
                    <span>Approved</span>
                    <span class="badge {{ $status === 'approved' ? 'bg-white text-success' : 'bg-success-subtle text-success' }}">{{ $counts['approved'] }}</span>
                </a>
                <a href="{{ route('superadmin.agent-requests.index', ['status' => 'rejected', 'search' => $search]) }}"
                   class="modern-filter-btn {{ $status === 'rejected' ? 'btn-danger text-white' : 'btn-outline-danger' }}">
                    <i class="bi bi-x-circle"></i>
                    <span>Rejected</span>
                    <span class="badge {{ $status === 'rejected' ? 'bg-white text-danger' : 'bg-danger-subtle text-danger' }}">{{ $counts['rejected'] }}</span>
                </a>
            </div>

            <!-- Search Form -->
            <form method="GET" action="{{ route('superadmin.agent-requests.index') }}" class="d-flex gap-2">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="input-group input-group-sm" style="min-width: 270px;">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control border-start-0"
                           placeholder="Search agent name, ID, phone..." value="{{ $search }}">
                    @if($search)
                        <a href="{{ route('superadmin.agent-requests.index', ['status' => $status]) }}" class="btn btn-outline-secondary">Clear</a>
                    @endif
                </div>
                <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3">Search</button>
            </form>
        </div>
    </div>
</div>

{{-- ── 4. Requests Table ────────────────────────────────────────────────── --}}
<div class="modern-table-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
            <thead class="table-light">
                <tr>
                    <th class="ps-4 py-3">Request #</th>
                    <th class="py-3">Agent</th>
                    <th class="py-3">Requested Modifications</th>
                    <th class="py-3">Priority</th>
                    <th class="py-3">Verification Link</th>
                    <th class="py-3">Status</th>
                    <th class="py-3">Submitted</th>
                    <th class="text-end pe-4 py-3">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $req)
                <tr class="{{ $req->is_urgent && $req->isPending() ? 'table-row-urgent' : '' }}">
                    <td class="ps-4 fw-bold font-monospace text-primary">
                        {{ $req->request_number }}
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-2.5">
                            @if($req->agent?->profile_image_url)
                                <img src="{{ $req->agent->profile_image_url }}" alt="" class="rounded-circle object-fit-cover border" style="width: 36px; height: 36px;">
                            @else
                                <div class="rounded-circle bg-light border text-dark fw-bold d-flex align-items-center justify-content-center shadow-sm" style="width: 36px; height: 36px; font-size: 0.8rem;">
                                    {{ strtoupper(substr($req->agent?->name ?? 'AG', 0, 2)) }}
                                </div>
                            @endif
                            <div>
                                <div class="fw-semibold text-heading">{{ $req->agent?->name ?? 'Unknown Agent' }}</div>
                                <div class="text-muted font-monospace" style="font-size: 0.76rem;">
                                    {{ $req->agent?->agent_id ?: ($req->agent?->member_code ?: '—') }}
                                    @if($req->agent?->rank)
                                        &bull; {{ $req->agent->rank->name }}
                                    @endif
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        @if(is_array($req->requested_changes))
                            <div class="d-flex flex-column gap-1">
                                @foreach($req->requested_changes as $key => $chg)
                                    <div class="small" style="max-width: 280px; overflow-wrap: anywhere;">
                                        <span class="badge bg-light text-dark border me-1">{{ $chg['field'] ?? ucfirst($key) }}</span>
                                        @if($key === 'profile_image' || str_contains(strtolower((string) ($chg['field'] ?? '')), 'photo') || str_contains(strtolower((string) ($chg['field'] ?? '')), 'image'))
                                            <span class="text-muted">{{ $chg['old'] ? 'Previous photo' : 'None' }}</span>
                                            <i class="bi bi-arrow-right small text-muted mx-1"></i>
                                            <span class="text-success fw-bold">New photo uploaded</span>
                                        @else
                                            <span class="text-danger text-decoration-line-through me-1">{{ \Illuminate\Support\Str::limit($chg['old'] ?: 'None', 32) }}</span>
                                            <i class="bi bi-arrow-right small text-muted"></i>
                                            <span class="text-success fw-bold ms-1">{{ \Illuminate\Support\Str::limit($chg['new'] ?: 'None', 32) }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($req->is_urgent)
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-0.5 rounded-pill" style="font-size: 0.74rem;">
                                <i class="bi bi-lightning-charge-fill me-0.5"></i> URGENT
                            </span>
                        @else
                            <span class="badge bg-light text-muted border px-2 py-0.5 rounded-pill" style="font-size: 0.74rem;">
                                Normal
                            </span>
                        @endif
                    </td>
                    <td>
                        @if($req->supporting_link)
                            @php
                                $safeLink = trim((string) $req->supporting_link);
                                $isSafeHttpLink = filter_var($safeLink, FILTER_VALIDATE_URL) !== false
                                    && \Illuminate\Support\Str::startsWith(strtolower($safeLink), ['http://', 'https://']);
                            @endphp
                            @if($isSafeHttpLink)
                                <a href="{{ $safeLink }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm py-0.5 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.78rem;" title="{{ $safeLink }}">
                                    <i class="bi bi-link-45deg"></i>
                                    <span>Attached Link</span>
                                </a>
                            @else
                                <span class="text-muted small" title="Unsupported link protocol">{{ \Illuminate\Support\Str::limit($safeLink, 36) }}</span>
                            @endif
                        @else
                            <span class="text-muted small">None</span>
                        @endif
                    </td>
                    <td>
                        @if($req->isPending())
                            <span class="badge bg-warning text-dark px-2.5 py-1 rounded-pill fw-semibold" style="font-size: 0.74rem;">
                                <i class="bi bi-hourglass-split me-1"></i>Pending Review
                            </span>
                        @elseif($req->isApproved())
                            <span class="badge bg-success text-white px-2.5 py-1 rounded-pill fw-semibold" style="font-size: 0.74rem;">
                                <i class="bi bi-check-circle-fill me-1"></i>Approved
                            </span>
                        @elseif($req->isRejected())
                            <span class="badge bg-danger text-white px-2.5 py-1 rounded-pill fw-semibold" style="font-size: 0.74rem;">
                                <i class="bi bi-x-circle-fill me-1"></i>Rejected
                            </span>
                        @endif
                    </td>
                    <td class="text-muted" style="font-size: 0.8rem;">
                        {{ $req->created_at->format('d M Y') }}
                        <div class="text-muted" style="font-size: 0.74rem;">{{ $req->created_at->format('h:i A') }}</div>
                    </td>
                    <td class="text-end pe-4">
                        <a href="{{ route('superadmin.agent-requests.show', $req) }}" class="btn btn-sm {{ $req->isPending() ? 'btn-primary' : 'btn-outline-secondary' }} px-3 rounded-pill d-inline-flex align-items-center gap-1">
                            <i class="bi bi-eye"></i>
                            <span>Review</span>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-5 text-muted">
                        <div class="icon-badge-box icon-badge-secondary rounded-circle mx-auto mb-2" style="width: 48px; height: 48px;">
                            <i class="bi bi-inbox fs-4"></i>
                        </div>
                        <div class="fw-semibold text-heading small">No profile change requests found</div>
                        <div class="text-muted small">When agents submit profile modification requests, they will appear here.</div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($requests->hasPages())
    <div class="p-3 border-top bg-light-subtle">
        {{ $requests->links() }}
    </div>
    @endif
</div>
@endsection
