@extends('superadmin.layouts.app')

@section('page-title', 'Create Deposit Type')

@section('content')
<div class="container-fluid py-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <nav aria-label="breadcrumb" class="mb-1">
                <ol class="breadcrumb mb-0 small">
                    <li class="breadcrumb-item"><a href="{{ route('admin.deposit-types.index') }}">Deposit Types</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Create</li>
                </ol>
            </nav>
            <h3 class="mb-0 fw-bold" style="color: var(--text-heading);">Create Deposit Type</h3>
            <p class="mb-0 small" style="color: var(--text-muted);">
                Define a new deposit type (e.g., FD, DD, RD, Kisan) with default Commission Duration, Payment Pay, and Payment Out schedule.
            </p>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Please correct the following errors:</div>
            <ul class="mb-0 ps-3 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.deposit-types.store') }}" method="POST">
        @csrf
        @include('admin.deposit-types._form')
    </form>
</div>
@endsection
