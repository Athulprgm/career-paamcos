@extends('superadmin.layouts.app')

@section('page-title', isset($clonedScheme) ? 'Clone Deposit Scheme' : 'Create Deposit Scheme')

@section('content')
<div class="container-fluid py-2">
    @php
        $initialSchemeName = old(
            'name',
            isset($clonedScheme) ? ($suggestedName ?? ($clonedScheme->name.' (Copy)')) : ''
        );
        $initialSchemeCode = old(
            'code',
            isset($clonedScheme) ? ($suggestedCode ?? '') : ''
        );
        $isInitialMrp = (bool) (
            stripos($initialSchemeName, 'MRP') !== false ||
            stripos($initialSchemeName, 'MONTHLY RETURN') !== false ||
            (isset($clonedScheme) && $clonedScheme->isMrpEnabled())
        );
    @endphp

    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <nav aria-label="breadcrumb" class="mb-1">
                <ol class="breadcrumb mb-0 small">
                    <li class="breadcrumb-item"><a href="{{ route('admin.deposit-schemes.index') }}">Deposit Schemes</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ isset($clonedScheme) ? 'Clone' : 'Create' }}</li>
                </ol>
            </nav>
            <h3 class="mb-0 fw-bold" style="color: var(--text-heading);">
                {{ isset($clonedScheme) ? 'Clone Deposit Scheme' : 'Create Deposit Scheme' }}
            </h3>
            <p class="mb-0 small" style="color: var(--text-muted);">
                @if(isset($clonedScheme))
                    Cloning from Scheme: {{ $clonedScheme->name }} ({{ $clonedScheme->code }}). Customize settings or adjust Deposit Type rules before saving.
                @else
                    Configure a new Deposit Scheme synchronized with a master Deposit Type.
                @endif
            </p>
        </div>

        <a href="{{ route('admin.deposit-schemes.index') }}" class="btn btn-outline-secondary fw-semibold">
            <i class="bi bi-arrow-left me-1"></i> Back to Schemes
        </a>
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

    <form action="{{ route('admin.deposit-schemes.store') }}" method="POST" id="schemeCreateForm">
        @csrf
        @if(isset($clonedScheme))
            <input type="hidden" name="cloned_from_id" value="{{ $clonedScheme->id }}">
        @endif

        @include('admin.deposit-schemes.partials.form-fields', [
            'mode' => isset($clonedScheme) ? 'clone' : 'create',
            'scheme' => $clonedScheme ?? null,
            'schemeNameValue' => $initialSchemeName,
            'schemeCodeValue' => $initialSchemeCode,
            'isInitialMrp' => $isInitialMrp,
        ])

        <div class="d-flex justify-content-between align-items-center mb-5 pb-3">
            <a href="{{ route('admin.deposit-schemes.index') }}" class="btn btn-outline-secondary fw-semibold">
                <i class="bi bi-x-circle me-1"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary fw-semibold px-4 py-2">
                <i class="bi bi-check2-circle me-1"></i>
                {{ isset($clonedScheme) ? 'Save Cloned Scheme' : 'Create Deposit Scheme' }}
            </button>
        </div>
    </form>
</div>
@endsection
