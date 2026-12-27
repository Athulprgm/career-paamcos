@extends('superadmin.layouts.app')

@section('page-title', 'Review Request #' . $changeRequest->request_number)

@section('content')
<style>
/* ─── Minimal Modern Review Styles ────────────────────────────────────────── */
.modern-review-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 16px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 4px 14px -3px rgba(15, 23, 42, 0.03);
    overflow: hidden;
}

.modern-review-header {
    padding: 1.15rem 1.4rem;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    background: transparent;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.icon-badge-box {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    flex-shrink: 0;
}

.icon-badge-primary {
    background: rgba(20, 83, 45, 0.09);
    color: var(--color-primary, #14532D);
}

.icon-badge-danger {
    background: rgba(239, 68, 68, 0.1);
    color: #DC2626;
}

.icon-badge-success {
    background: rgba(16, 185, 129, 0.12);
    color: #059669;
}

.diff-card-row {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid rgba(226, 232, 240, 0.7);
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.diff-card-row:last-child {
    border-bottom: none;
}

@media (min-width: 768px) {
    .diff-card-row {
        flex-direction: row;
        align-items: center;
    }
}

.diff-col-field {
    width: 100%;
    max-width: 200px;
    font-weight: 600;
    color: var(--text-heading, #0F172A);
    font-size: 0.88rem;
}

.diff-col-values {
    flex-grow: 1;
    display: flex;
    align-items: center;
    gap: 1rem;
    flex-wrap: wrap;
}

.diff-box-old {
    background: rgba(15, 23, 42, 0.03);
    border: 1px solid var(--border-color, #E2E8F0);
    border-radius: 10px;
    padding: 0.55rem 0.85rem;
    font-size: 0.88rem;
    min-width: 180px;
}

.diff-box-new {
    background: rgba(16, 185, 129, 0.07);
    border: 1px solid rgba(16, 185, 129, 0.25);
    border-radius: 10px;
    padding: 0.55rem 0.85rem;
    font-size: 0.88rem;
    min-width: 180px;
}
</style>

{{-- ── 1. Page Header ──────────────────────────────────────────────────────── --}}
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1.5">
            <a href="{{ route('superadmin.agent-requests.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-1 d-inline-flex align-items-center gap-1">
                <i class="bi bi-arrow-left"></i>
                <span>All Requests</span>
            </a>
            <span class="text-muted">/</span>
            <span class="fw-bold font-monospace text-primary">#{{ $changeRequest->request_number }}</span>
        </div>
        <h1 class="page-title mb-0">Review Profile Change Request</h1>
    </div>
    <div class="d-flex align-items-center gap-2">
        @if($changeRequest->is_urgent)
            <span class="badge bg-danger text-white px-3 py-1.5 rounded-pill fw-bold shadow-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-lightning-charge-fill"></i>
                <span>URGENT PRIORITY</span>
            </span>
        @endif

        @if($changeRequest->isPending())
            <span class="badge bg-warning text-dark px-3 py-1.5 rounded-pill fw-bold d-inline-flex align-items-center gap-1">
                <i class="bi bi-hourglass-split"></i>
                <span>Pending Review</span>
            </span>
        @elseif($changeRequest->isApproved())
            <span class="badge bg-success text-white px-3 py-1.5 rounded-pill fw-bold d-inline-flex align-items-center gap-1">
                <i class="bi bi-check-circle-fill"></i>
                <span>Approved & Applied</span>
            </span>
        @elseif($changeRequest->isRejected())
            <span class="badge bg-danger text-white px-3 py-1.5 rounded-pill fw-bold d-inline-flex align-items-center gap-1">
                <i class="bi bi-x-circle-fill"></i>
                <span>Rejected</span>
            </span>
        @endif
    </div>
</div>

{{-- ── 2. Alerts ────────────────────────────────────────────────────────── --}}
@if(session('success'))
<div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-3 mb-4 py-3 px-3.5 rounded-4 border-0 shadow-sm"
     style="background: var(--status-active-bg); border-left: 4px solid var(--color-accent) !important; color: var(--status-active-text);" role="alert">
    <div class="icon-badge-box icon-badge-success rounded-circle flex-shrink-0" style="width: 32px; height: 32px;">
        <i class="bi bi-check2-circle fs-5"></i>
    </div>
    <div class="flex-grow-1 small fw-semibold">{{ session('success') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-3 mb-4 py-3 px-3.5 rounded-4 border-0 shadow-sm"
     style="background: #FEF2F2; border-left: 4px solid #EF4444 !important; color: #991B1B;" role="alert">
    <div class="icon-badge-box icon-badge-danger rounded-circle flex-shrink-0" style="width: 32px; height: 32px;">
        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
    </div>
    <div class="flex-grow-1 small fw-semibold">{{ session('error') }}</div>
    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

{{-- ── 3. Main Review Content ───────────────────────────────────────────── --}}
<div class="row g-4">
    <!-- Left Column: Agent Profile Summary -->
    <div class="col-lg-4">
        <div class="modern-review-card h-100">
            <div class="modern-review-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-person-badge"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Agent Summary</h6>
                        <small class="text-muted">Registered profile details</small>
                    </div>
                </div>
            </div>
            <div class="p-4">
                <div class="text-center pb-4 mb-3 border-bottom">
                    <div class="position-relative d-inline-block mb-2.5">
                        @if($agent?->profile_image_url)
                            <img src="{{ $agent->profile_image_url }}" alt="{{ $agent->name }}"
                                 class="rounded-circle border border-2 shadow-sm object-fit-cover bg-white"
                                 style="width: 80px; height: 80px;">
                        @else
                            <div class="rounded-circle shadow-sm d-flex align-items-center justify-content-center text-white fw-bold mx-auto"
                                 style="width: 80px; height: 80px; font-size: 1.6rem; background: var(--color-primary, #14532D);">
                                {{ strtoupper(substr($agent?->name ?? 'AG', 0, 2)) }}
                            </div>
                        @endif
                    </div>

                    <h5 class="fw-bold text-heading mb-0.5 text-truncate">{{ $agent?->name }}</h5>
                    <div class="text-muted small text-truncate mb-2">{{ $agent?->email ?: 'No email registered' }}</div>

                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 rounded-pill small fw-medium">
                        {{ $agent?->rank?->name ?? 'Agent' }} (Level {{ $agent?->rank?->level ?? 1 }})
                    </span>
                </div>

                <div class="d-flex flex-column gap-3 small">
                    <div>
                        <div class="text-muted mb-0.5" style="font-size: 0.76rem;">Agent ID / Member Code</div>
                        <code class="px-2 py-0.5 bg-light border rounded text-primary fw-bold font-monospace small">
                            {{ $agent?->agent_id ?: ($agent?->member_code ?: '—') }}
                        </code>
                    </div>

                    <div>
                        <div class="text-muted mb-0.5" style="font-size: 0.76rem;">Current Mobile Number</div>
                        <div class="fw-semibold text-heading font-monospace">
                            <i class="bi bi-telephone text-primary me-1"></i>{{ $agent?->phone ?: '—' }}
                        </div>
                    </div>

                    <div>
                        <div class="text-muted mb-0.5" style="font-size: 0.76rem;">Branch Affiliation</div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5 rounded-pill small">
                            <i class="bi bi-geo-alt me-1"></i>Free Field Worker
                        </span>
                    </div>

                    @if($agent?->place)
                    <div>
                        <div class="text-muted mb-0.5" style="font-size: 0.76rem;">Current Operating Locality</div>
                        <span class="fw-medium text-heading">{{ $agent->place }}</span>
                    </div>
                    @endif

                    @if($agent?->address)
                    <div>
                        <div class="text-muted mb-0.5" style="font-size: 0.76rem;">Residential Address</div>
                        <div class="text-secondary small">{{ $agent->address }}</div>
                    </div>
                    @endif

                    <div class="pt-3 border-top d-flex justify-content-between text-muted" style="font-size: 0.8rem;">
                        <span>Submitted At:</span>
                        <strong class="text-heading">{{ $changeRequest->created_at->format('d M Y, h:i A') }}</strong>
                    </div>

                    <div class="d-flex justify-content-between text-muted" style="font-size: 0.8rem;">
                        <span>Agent Joined:</span>
                        <strong class="text-heading">{{ $agent?->joining_date?->format('d M Y') ?? '—' }}</strong>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-top">
                    @if($agent)
                        <a href="{{ route('admin.agents.edit', $agent) }}" class="btn btn-outline-secondary btn-sm w-100 rounded-pill d-inline-flex align-items-center justify-content-center gap-1">
                            <i class="bi bi-person-gear"></i>
                            <span>View Agent in Directory</span>
                        </a>
                    @else
                        <div class="btn btn-outline-secondary btn-sm w-100 rounded-pill disabled d-inline-flex align-items-center justify-content-center gap-1" aria-disabled="true">
                            <i class="bi bi-person-x"></i>
                            <span>Agent Profile Unavailable / Archived</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Requested Changes Comparison & Review Decision Form -->
    <div class="col-lg-8 d-flex flex-column gap-4">

        @if($changeRequest->is_urgent)
        <div class="alert alert-danger d-flex align-items-center gap-3 p-3.5 shadow-sm rounded-4 border-0"
             style="background: #FEF2F2; border-left: 4px solid #EF4444 !important; color: #991B1B;">
            <div class="icon-badge-box icon-badge-danger rounded-circle flex-shrink-0" style="width: 40px; height: 40px;">
                <i class="bi bi-lightning-charge-fill fs-4"></i>
            </div>
            <div>
                <strong class="d-block">High Priority / Urgent Request</strong>
                <span class="small">The agent has designated this edit as an urgent requirement (e.g. SIM card change, lost phone). Please review promptly.</span>
            </div>
        </div>
        @endif

        <!-- 1. Comparison of Requested Changes -->
        <div class="modern-review-card">
            <div class="modern-review-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-arrow-left-right"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Requested Profile Changes</h6>
                        <small class="text-muted">Field-by-field diff comparison</small>
                    </div>
                </div>
                <span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill small fw-medium">
                    Diff Verification
                </span>
            </div>
            <div>
                @if(is_array($changeRequest->requested_changes) && count($changeRequest->requested_changes) > 0)
                    @foreach($changeRequest->requested_changes as $key => $change)
                    <div class="diff-card-row">
                        <div class="diff-col-field">
                            <span class="text-heading">{{ $change['field'] ?? ucfirst($key) }}</span>
                        </div>
                        <div class="diff-col-values">
                            <!-- Old Value -->
                            <div class="diff-box-old">
                                <div class="text-muted small mb-0.5" style="font-size: 0.72rem;">CURRENT VALUE</div>
                                @if($key === 'profile_image')
                                    @if($change['old'])
                                        <img src="{{ asset('storage/' . ltrim($change['old'], '/')) }}" alt="" class="rounded-circle object-fit-cover border" style="width: 42px; height: 42px;">
                                    @else
                                        <span class="badge bg-light text-muted border">Default / None</span>
                                    @endif
                                @else
                                    <span class="text-decoration-line-through text-muted">{{ $change['old'] ?: '—' }}</span>
                                @endif
                            </div>

                            <i class="bi bi-arrow-right text-muted fs-5 d-none d-md-inline-block"></i>

                            <!-- New Value -->
                            <div class="diff-box-new">
                                <div class="text-success small mb-0.5 fw-semibold" style="font-size: 0.72rem;">REQUESTED NEW VALUE</div>
                                @if($key === 'profile_image')
                                    @if($change['new'])
                                        <div class="d-flex align-items-center gap-2">
                                            <img src="{{ asset('storage/' . ltrim($change['new'], '/')) }}" alt="" class="rounded-circle object-fit-cover border border-success shadow-sm" style="width: 48px; height: 48px;">
                                            <span class="badge bg-success text-white small">New Photo</span>
                                        </div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                @elseif(($change['action'] ?? null) === 'delete')
                                    <span class="badge bg-danger text-white px-2 py-1 rounded-pill">
                                        <i class="bi bi-trash3 me-1"></i> Request to Delete / Remove Email
                                    </span>
                                @else
                                    <strong class="text-success font-monospace fs-6">{{ $change['new'] }}</strong>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                @else
                    <div class="p-4 text-center text-muted small">No explicit field modifications detected in this request.</div>
                @endif
            </div>
        </div>

        <!-- 2. Supporting Reason & Verification Link -->
        <div class="modern-review-card">
            <div class="modern-review-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-chat-left-quote-fill"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Reason & Verification Link</h6>
                        <small class="text-muted">Supporting explanation submitted by agent</small>
                    </div>
                </div>
            </div>
            <div class="p-4">
                <div class="mb-3">
                    <label class="form-label text-muted small fw-semibold mb-1">Reason Provided by Agent:</label>
                    <div class="p-3 bg-light rounded-3 text-heading small" style="line-height: 1.5;">
                        {{ $changeRequest->reason ?: 'No justification statement provided by agent.' }}
                    </div>
                </div>

                @if($changeRequest->supporting_link)
                @php
                    $safeLink = trim((string) $changeRequest->supporting_link);
                    $isSafeHttpLink = filter_var($safeLink, FILTER_VALIDATE_URL) !== false
                        && \Illuminate\Support\Str::startsWith(strtolower($safeLink), ['http://', 'https://']);
                @endphp
                <div>
                    <label class="form-label text-muted small fw-semibold mb-1">Supporting Verification Document / Link:</label>
                    <div class="p-3 rounded-3 d-flex align-items-center justify-content-between gap-3"
                         style="background: rgba(20, 83, 45, 0.05); border: 1px solid rgba(20, 83, 45, 0.15);">
                        <div class="d-flex align-items-center gap-2 {{ $isSafeHttpLink ? 'text-primary' : 'text-muted' }} small text-truncate">
                            <i class="bi bi-link-45deg fs-4"></i>
                            <span class="font-monospace text-truncate">{{ $safeLink }}</span>
                        </div>
                        @if($isSafeHttpLink)
                            <a href="{{ $safeLink }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm rounded-pill px-3 flex-shrink-0 d-inline-flex align-items-center gap-1">
                                <span>Open Link</span>
                                <i class="bi bi-box-arrow-up-right small"></i>
                            </a>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary border flex-shrink-0">Unsupported Link</span>
                        @endif
                    </div>
                </div>
                @endif
            </div>
        </div>

        <!-- 3. Superadmin Decision & Action Form -->
        <div class="modern-review-card">
            <div class="modern-review-header">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="icon-badge-box icon-badge-primary">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold text-heading mb-0">Superadmin Review Decision</h6>
                        <small class="text-muted">Approve and apply to database or reject request</small>
                    </div>
                </div>
            </div>
            <div class="p-4">
                @if($changeRequest->isPending())
                    <p class="small text-muted mb-3.5">
                        <i class="bi bi-info-circle me-1 text-primary"></i> Approving this request will <strong>immediately update</strong> the agent's profile record and linked user credentials in the database.
                    </p>

                    <div class="mb-3.5">
                        <label for="admin_remarks" class="form-label fw-semibold text-heading small mb-1.5">
                            Superadmin Remarks / Audit Notes <span class="text-muted fw-normal">(Optional for approval, recommended for rejection)</span>
                        </label>
                        <textarea id="admin_remarks" rows="2" class="form-control modern-form-control"
                                  placeholder="Enter any reviewer remarks or reasons for this decision..."></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2.5 pt-3 border-top">
                        <!-- Reject Form -->
                        <form method="POST" action="{{ route('superadmin.agent-requests.reject', $changeRequest) }}"
                              onsubmit="document.getElementById('reject_remarks').value = document.getElementById('admin_remarks').value; return confirm('Are you sure you want to REJECT this profile change request?');">
                            @csrf
                            <input type="hidden" name="admin_remarks" id="reject_remarks">
                            <button type="submit" class="btn btn-outline-danger px-4 rounded-pill fw-medium d-inline-flex align-items-center gap-1.5">
                                <i class="bi bi-x-circle"></i>
                                <span>Reject Request</span>
                            </button>
                        </form>

                        <!-- Approve Form -->
                        <form method="POST" action="{{ route('superadmin.agent-requests.approve', $changeRequest) }}"
                              onsubmit="document.getElementById('approve_remarks').value = document.getElementById('admin_remarks').value; return confirm('Are you sure you want to APPROVE and apply these changes to the agent profile?');">
                            @csrf
                            <input type="hidden" name="admin_remarks" id="approve_remarks">
                            <button type="submit" class="btn btn-success px-4 rounded-pill fw-bold shadow-sm d-inline-flex align-items-center gap-1.5">
                                <i class="bi bi-check2-circle"></i>
                                <span>Approve & Apply Changes</span>
                            </button>
                        </form>
                    </div>

                @else
                    <!-- Resolution Audit Stamp -->
                    <div class="d-flex align-items-center gap-3 p-3 rounded-3 mb-3"
                         style="background: {{ $changeRequest->isApproved() ? 'rgba(16, 185, 129, 0.08)' : 'rgba(239, 68, 68, 0.08)' }}; border: 1px solid {{ $changeRequest->isApproved() ? 'rgba(16, 185, 129, 0.25)' : 'rgba(239, 68, 68, 0.25)' }};">
                        <div class="icon-badge-box {{ $changeRequest->isApproved() ? 'icon-badge-success' : 'icon-badge-danger' }} rounded-circle flex-shrink-0" style="width: 44px; height: 44px;">
                            <i class="bi {{ $changeRequest->isApproved() ? 'bi-check2-circle' : 'bi-x-circle' }} fs-4"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-0 {{ $changeRequest->isApproved() ? 'text-success' : 'text-danger' }}">
                                {{ $changeRequest->isApproved() ? 'Request Approved & Applied' : 'Request Rejected' }}
                            </h6>
                            <div class="text-muted small mt-0.5">
                                Reviewed by <strong>{{ $changeRequest->reviewer?->name ?? 'Super Administrator' }}</strong>
                                on {{ $changeRequest->reviewed_at?->format('d M Y, h:i A') }}
                            </div>
                        </div>
                    </div>

                    @if($changeRequest->admin_remarks)
                    <div class="p-3 bg-light rounded-3 text-secondary small">
                        <strong>Superadmin Audit Remarks:</strong> {{ $changeRequest->admin_remarks }}
                    </div>
                    @endif
                @endif
            </div>
        </div>

    </div>
</div>
@endsection
