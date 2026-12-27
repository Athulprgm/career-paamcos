@extends('superadmin.layouts.app')

@section('page-title', 'Post-Promotion Reversal Reviews')

@section('content')
<div class="mb-3">
    <h1 class="h4 fw-bold text-dark mb-1">Post-Promotion Reversal Reviews</h1>
    <p class="text-muted small mb-0">
        Deposits cancelled or reversed after a promotion are never automatically downgraded. Review and resolve each case with mandatory notes.
    </p>
</div>

@include('superadmin.promotion-management._nav')

@if(session('success'))<div class="alert alert-success py-2 small">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger py-2 small"><ul class="mb-0">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul></div>@endif

<div class="card border mb-4">
    <div class="card-header bg-white py-2 fw-semibold small">Pending Reviews</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light"><tr><th>Contribution</th><th>Agent</th><th>Deposit</th><th class="text-end">Credited</th><th>Reversal Reason</th><th style="width:360px;">Resolution</th></tr></thead>
            <tbody>
                @forelse($pendingReviews as $item)
                <tr>
                    <td class="fw-semibold">{{ $item->contribution_number }}</td>
                    <td>{{ $item->agent?->name }}<div>{{ $item->agent?->branch?->name }}</div></td>
                    <td>{{ $item->deposit?->deposit_number }}<div>{{ $item->scheme?->name }}</div></td>
                    <td class="text-end fw-semibold text-danger">₹{{ number_format((float) $item->credited_amount, 2) }}</td>
                    <td>{{ $item->reversal_reason }}</td>
                    <td>
                        <form method="POST" action="{{ route('superadmin.promotion-management.reversals.resolve', $item) }}" class="d-flex flex-column gap-1">
                            @csrf
                            <div class="d-flex gap-1">
                                <select name="decision" class="form-select form-select-sm" required>
                                    <option value="{{ \App\Models\PromotionContribution::REVIEW_KEPT_RANK }}">Keep Rank (Waive)</option>
                                    <option value="{{ \App\Models\PromotionContribution::REVIEW_DEDUCTED }}">Deduct Next Cycle</option>
                                    <option value="{{ \App\Models\PromotionContribution::REVIEW_DOWNGRADED }}">Approve Downgrade (Super Admin)</option>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm text-nowrap">Resolve</button>
                            </div>
                            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Mandatory review notes..." required>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No post-promotion reversals pending review.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($pendingReviews->hasPages())<div class="card-footer bg-white py-2">{{ $pendingReviews->links() }}</div>@endif
</div>

<div class="card border">
    <div class="card-header bg-white py-2 fw-semibold small">Recently Resolved</div>
    <div class="table-responsive">
        <table class="table table-sm small mb-0">
            <thead class="table-light"><tr><th>Ref</th><th>Agent</th><th class="text-end">Amount</th><th>Decision</th><th>Notes</th><th>Reviewed By</th></tr></thead>
            <tbody>
                @forelse($resolvedReviews as $r)
                <tr>
                    <td>{{ $r->contribution_number }}</td>
                    <td>{{ $r->agent?->name }}</td>
                    <td class="text-end">₹{{ number_format((float) $r->credited_amount, 2) }}</td>
                    <td><span class="badge bg-info text-dark">{{ strtoupper(str_replace('_', ' ', $r->post_promotion_review_status)) }}</span></td>
                    <td>{{ $r->post_promotion_review_notes }}</td>
                    <td>{{ $r->reviewedBy?->name }} ({{ $r->reviewed_at?->format('d M Y') }})</td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-3">No resolved reversal reviews yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
