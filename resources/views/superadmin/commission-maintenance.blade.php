@extends('superadmin.layouts.app')

@section('page-title', 'Commission Maintenance')

@section('content')
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="page-breadcrumb mb-1">
            <span>Super Admin</span>
            <span class="mx-1.5 text-muted">/</span>
            <span class="text-heading fw-medium">Commission Maintenance</span>
        </div>
        <h1 class="page-title mb-0">Commission Live Fix &amp; Diagnostics</h1>
        <small class="text-muted">No SSH/CMD required — inspect loaded code, clear cache &amp; OPcache, run migrations, and reconcile PENDING commissions.</small>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('superadmin.dashboard') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Dashboard
        </a>
        <a href="{{ route('superadmin.commission-maintenance') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-clockwise me-1"></i> Refresh Status
        </a>
    </div>
</div>

@if($actionResult)
    <div class="alert {{ $actionResult['ok'] ? 'alert-success' : 'alert-danger' }} rounded-4 shadow-sm mb-4">
        <div class="fw-bold mb-1">{{ $actionResult['title'] }}</div>
        <div class="small">{{ $actionResult['message'] }}</div>
        @if(!empty($actionResult['output']))
            <pre class="bg-dark text-light rounded-3 p-3 mt-2 mb-0 small" style="white-space: pre-wrap;">{{ $actionResult['output'] }}</pre>
        @endif
    </div>
@endif

<div class="card border shadow-sm rounded-4 mb-4">
    <div class="card-header bg-white py-3 px-4">
        <h6 class="fw-bold mb-0">One-Click Live Actions</h6>
        <small class="text-muted">Run in order: 1) Clear Cache &amp; OPcache → 2) Run Pending Migrations (if any) → 3) Audit Dry-Run → 4) Reconcile PENDING.</small>
    </div>
    <div class="card-body p-4">
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('superadmin.commission-maintenance.execute') }}">
                @csrf
                <input type="hidden" name="action" value="clear_cache">
                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold">
                    <i class="bi bi-trash3 me-1"></i> 1. Clear Cache &amp; Flush OPcache
                </button>
            </form>

            <form method="POST" action="{{ route('superadmin.commission-maintenance.execute') }}"
                  onsubmit="return confirm('Run any pending database migrations on the live database? Make sure you have a database backup first.');">
                @csrf
                <input type="hidden" name="action" value="migrate">
                <button type="submit" class="btn btn-outline-warning btn-sm rounded-pill px-3 fw-semibold">
                    <i class="bi bi-database-up me-1"></i> 2. Run Pending Migrations
                </button>
            </form>

            <form method="POST" action="{{ route('superadmin.commission-maintenance.execute') }}">
                @csrf
                <input type="hidden" name="action" value="audit">
                <button type="submit" class="btn btn-outline-info btn-sm rounded-pill px-3 fw-semibold">
                    <i class="bi bi-search me-1"></i> 3. Audit Commissions (Dry-Run)
                </button>
            </form>

            <form method="POST" action="{{ route('superadmin.commission-maintenance.execute') }}"
                  onsubmit="return confirm('Recalculate deposits whose active commissions are all PENDING? APPROVED, PAYABLE, PAID, and collection-linked records are never modified.');">
                @csrf
                <input type="hidden" name="action" value="reconcile">
                <button type="submit" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i> 4. Reconcile PENDING Commissions
                </button>
            </form>
        </div>
    </div>
</div>

@if($auditReport && is_array($auditReport['summary'] ?? null))
    @php $summary = $auditReport['summary']; @endphp
    <div class="card border shadow-sm rounded-4 mb-4 overflow-hidden">
        <div class="card-header bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold mb-0">
                    Audit Report ({{ !empty($auditReport['dry_run']) ? 'Dry-Run — No Changes Saved' : 'Applied — PENDING Deposits Only' }})
                </h6>
                <small class="text-muted">Executed at {{ $auditReport['executed_at'] ?? '' }}</small>
            </div>
            <span class="badge {{ ($summary['deposits_with_discrepancies'] ?? 0) > 0 ? 'bg-warning text-dark' : 'bg-success text-white' }} rounded-pill px-3 py-1">
                {{ $summary['deposits_with_discrepancies'] ?? 0 }} Discrepancies
            </span>
        </div>
        <div class="card-body p-4">
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">Deposits Audited</div>
                        <div class="fs-5 fw-bold">{{ $summary['deposits_audited'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">Reconciled</div>
                        <div class="fs-5 fw-bold text-success">{{ $summary['reconciled_deposits'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">Manual Review</div>
                        <div class="fs-5 fw-bold text-warning-emphasis">{{ $summary['manual_adjustment_required'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">Difference (₹)</div>
                        <div class="fs-5 fw-bold">₹{{ number_format((float) ($summary['total_difference'] ?? 0), 2) }}</div>
                    </div>
                </div>
            </div>

            @if(!empty($auditReport['findings']))
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Deposit #</th>
                                <th>Scheme</th>
                                <th class="text-end">Before (₹)</th>
                                <th class="text-end">Expected (₹)</th>
                                <th class="text-end">After (₹)</th>
                                <th class="text-end">Diff (₹)</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($auditReport['findings'] as $finding)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $finding['deposit_number'] ?? '—' }}</td>
                                    <td>{{ $finding['scheme_code'] ?? '—' }}</td>
                                    <td class="text-end font-monospace">{{ number_format((float) ($finding['actual_total'] ?? 0), 2) }}</td>
                                    <td class="text-end font-monospace">{{ number_format((float) ($finding['expected_total'] ?? 0), 2) }}</td>
                                    <td class="text-end font-monospace">{{ number_format((float) ($finding['after_total'] ?? 0), 2) }}</td>
                                    <td class="text-end font-monospace">{{ number_format((float) ($finding['difference'] ?? 0), 2) }}</td>
                                    <td>{{ $finding['action_taken'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-success small fw-semibold">All audited deposits already match the current commission rules.</div>
            @endif
        </div>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border shadow-sm rounded-4 h-100">
            <div class="card-header bg-white py-3 px-4">
                <h6 class="fw-bold mb-0">Live Environment &amp; Cache Status</h6>
            </div>
            <div class="card-body p-4 small">
                <dl class="row mb-0">
                    <dt class="col-sm-5 text-muted">Live App Folder</dt>
                    <dd class="col-sm-7 font-monospace">{{ $diagnostics['base_path'] }}</dd>

                    <dt class="col-sm-5 text-muted">PHP Version</dt>
                    <dd class="col-sm-7">{{ $diagnostics['php_version'] }}</dd>

                    <dt class="col-sm-5 text-muted">PHP OPcache</dt>
                    <dd class="col-sm-7">
                        @if($diagnostics['opcache_enabled'] === true)
                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Enabled</span>
                        @elseif($diagnostics['opcache_enabled'] === false)
                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Disabled</span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Unknown</span>
                        @endif
                    </dd>

                    <dt class="col-sm-5 text-muted">Route Cache File</dt>
                    <dd class="col-sm-7">{{ $diagnostics['route_cache_exists'] ? 'Cached (routes-v7.php)' : 'Not cached' }}</dd>

                    <dt class="col-sm-5 text-muted">Config Cache File</dt>
                    <dd class="col-sm-7">{{ $diagnostics['config_cache_exists'] ? 'Cached (config.php)' : 'Not cached' }}</dd>

                    <dt class="col-sm-5 text-muted">Compiled Blade Views</dt>
                    <dd class="col-sm-7">{{ $diagnostics['compiled_views_count'] }} file(s)</dd>

                    <dt class="col-sm-5 text-muted">Own Deposits (self_agent_id)</dt>
                    <dd class="col-sm-7">{{ $diagnostics['own_deposits_count'] !== null ? $diagnostics['own_deposits_count'] : 'Column missing' }}</dd>

                    <dt class="col-sm-5 text-muted">Commissions (Pending / Total)</dt>
                    <dd class="col-sm-7">
                        @if($diagnostics['total_commissions_count'] !== null)
                            {{ $diagnostics['pending_commissions_count'] }} / {{ $diagnostics['total_commissions_count'] }}
                        @else
                            Table missing
                        @endif
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border shadow-sm rounded-4 h-100">
            <div class="card-header bg-white py-3 px-4">
                <h6 class="fw-bold mb-0">Loaded Code Checks</h6>
            </div>
            <div class="card-body p-4">
                <ul class="list-group list-group-flush small">
                    @foreach($diagnostics['code_checks'] as $check)
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold font-monospace">{{ $check['label'] }}</div>
                                <div class="text-muted">{{ $check['file'] }}</div>
                            </div>
                            <span class="badge {{ $check['loaded'] ? 'bg-success' : 'bg-danger' }} rounded-pill px-2.5 py-1">
                                {{ $check['loaded'] ? 'Loaded' : 'Missing / Old' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card border shadow-sm rounded-4">
            <div class="card-header bg-white py-3 px-4">
                <h6 class="fw-bold mb-0">Required Commission Migrations (Dec 20–27)</h6>
            </div>
            <div class="card-body p-4">
                @if(!empty($diagnostics['migrations_error']))
                    <div class="alert alert-warning small mb-3">{{ $diagnostics['migrations_error'] }}</div>
                @endif
                <ul class="list-group list-group-flush small">
                    @foreach($diagnostics['migration_checks'] as $migration)
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                            <span class="font-monospace">{{ $migration['name'] }}</span>
                            <span class="badge {{ $migration['ran'] ? 'bg-success' : 'bg-warning text-dark' }} rounded-pill px-2.5 py-1">
                                {{ $migration['ran'] ? 'Ran' : 'Pending' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
