@extends('superadmin.layouts.app')

@section('page-title', 'Edit Deposit Scheme')

@section('content')
<div class="container-fluid py-2">
    @php
        $currentName = old('name', $depositScheme->name);
        $currentCode = old('code', $depositScheme->code);
        $isInitialMrp = (bool) (
            stripos($currentName, 'MRP') !== false ||
            stripos($currentName, 'MONTHLY RETURN') !== false ||
            $depositScheme->isMrpEnabled()
        );
    @endphp

    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <nav aria-label="breadcrumb" class="mb-1">
                <ol class="breadcrumb mb-0 small">
                    <li class="breadcrumb-item"><a href="{{ route('admin.deposit-schemes.index') }}">Deposit Schemes</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('admin.deposit-schemes.show', $depositScheme) }}">{{ $depositScheme->code }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Edit</li>
                </ol>
            </nav>
            <h3 class="mb-0 fw-bold" style="color: var(--text-heading);">
                Edit Deposit Scheme: <span class="text-primary">{{ $depositScheme->name }}</span>
            </h3>
            <p class="mb-0 small" style="color: var(--text-muted);">
                Update scheme rates, Deposit Type link, Commission Duration, Payment Pay &amp; Payment Out schedules.
            </p>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('admin.deposit-schemes.clone', $depositScheme) }}" class="btn btn-outline-info fw-semibold">
                <i class="bi bi-copy me-1"></i> Clone Scheme
            </a>
            <a href="{{ route('admin.deposit-schemes.show', $depositScheme) }}" class="btn btn-outline-secondary fw-semibold">
                <i class="bi bi-eye me-1"></i> View Details
            </a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Please fix the following validation errors:</div>
            <ul class="mb-0 ps-3 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.deposit-schemes.update', $depositScheme) }}" method="POST" id="schemeEditForm">
        @csrf
        @method('PUT')

        @include('admin.deposit-schemes.partials.form-fields', [
            'mode' => 'edit',
            'scheme' => $depositScheme,
            'schemeNameValue' => $currentName,
            'schemeCodeValue' => $currentCode,
            'isInitialMrp' => $isInitialMrp,
        ])

        <div class="d-flex justify-content-between align-items-center mb-5 pb-3">
            <a href="{{ route('admin.deposit-schemes.show', $depositScheme) }}" class="btn btn-outline-secondary fw-semibold">
                <i class="bi bi-x-circle me-1"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary fw-semibold px-4 py-2">
                <i class="bi bi-check2-circle me-1"></i> Update Deposit Scheme
            </button>
        </div>
    </form>
</div>
@endsection
