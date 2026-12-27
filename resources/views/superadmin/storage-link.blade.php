@extends('superadmin.layouts.app')

@section('page-title', 'Storage Link Utility')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="page-breadcrumb mb-1">
            <span>Super Admin</span>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium">Private Storage Link</span>
        </div>
        <h1 class="page-title mb-0">Storage Link Utility</h1>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('superadmin.dashboard') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Dashboard
        </a>
        <form method="POST" action="{{ route('superadmin.storage-link.apply') }}">
            @csrf
            <input type="hidden" name="force" value="1">
            <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-repeat me-1"></i> Force Relink
            </button>
        </form>
    </div>
</div>

<div class="card border shadow-sm rounded-4 overflow-hidden">
    <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center">
        <div>
            <h6 class="fw-bold mb-0">Configured Public Storage Links</h6>
            <small class="text-muted">Private maintenance endpoint for live deployments</small>
        </div>
        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1">
            <i class="bi bi-shield-check me-1"></i> Fallback Route Active
        </span>
    </div>
    <div class="card-body p-4">
        @foreach($results as $result)
            <div class="border rounded-3 p-3 mb-3 {{ $loop->last ? 'mb-0' : '' }}">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="fw-semibold font-monospace small">{{ $result['link'] }}</span>
                    @if(in_array($result['status'], ['linked', 'already_linked'], true))
                        <span class="badge bg-success text-white rounded-pill px-2.5 py-1">
                            {{ $result['status'] === 'linked' ? 'Linked' : 'Already Linked' }}
                        </span>
                    @elseif($result['status'] === 'fallback_active')
                        <span class="badge bg-info text-dark rounded-pill px-2.5 py-1">Fallback Active</span>
                    @else
                        <span class="badge bg-warning text-dark rounded-pill px-2.5 py-1">Action Needed</span>
                    @endif
                </div>
                <div class="small text-muted mb-2">
                    Target: <code class="text-dark">{{ $result['target'] }}</code>
                </div>
                <div class="small">{{ $result['message'] }}</div>

                @if($result['status'] === 'directory_exists')
                    <form method="POST" action="{{ route('superadmin.storage-link.apply') }}" class="mt-3"
                          onsubmit="return confirm('Copy any missing files into storage/app/public and replace the static directory with a symlink?');">
                        @csrf
                        <input type="hidden" name="replace_directory" value="1">
                        <button type="submit" class="btn btn-warning btn-sm rounded-pill px-3 fw-semibold">
                            <i class="bi bi-folder-symlink me-1"></i> Sync Files &amp; Convert to Symlink
                        </button>
                    </form>
                @elseif(in_array($result['status'], ['missing', 'empty_directory', 'broken_link'], true))
                    <form method="POST" action="{{ route('superadmin.storage-link.apply') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold">
                            <i class="bi bi-link-45deg me-1"></i> Create Storage Link
                        </button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
