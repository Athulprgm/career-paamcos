<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Digital Share Card — {{ $agent->member_code ?? $agent->agent_id }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f8faf9; color: #0f172a; font-family: 'Inter', system-ui, sans-serif; }
        .sheet-wrap { max-width: 880px; margin: 24px auto; padding: 0 14px; }
        .modern-section-card { background: #fff; border: 1px solid #cbd5e1; border-radius: 16px; overflow: hidden; box-shadow: 0 6px 24px rgba(15, 23, 42, 0.06); }
        .modern-card-header { padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .modern-card-body { padding: 20px; }
        .icon-badge-box { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: rgba(16, 185, 129, 0.12); color: #059669; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .sheet-wrap { margin: 0; max-width: 100%; }
            .modern-section-card { border: none; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="sheet-wrap">
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <div class="small text-muted fw-semibold">Official Member Shareholding Card</div>
            <div class="d-flex gap-2">
                <button onclick="window.print()" class="btn btn-dark btn-sm"><i class="bi bi-printer me-1"></i> Print Share Card</button>
                <button onclick="window.close()" class="btn btn-outline-secondary btn-sm">Close</button>
            </div>
        </div>

        @include('partials.agent-share-card', [
            'agent' => $agent,
            'shareAccount' => $shareAccount,
            'approvedShareInvoices' => $approvedShareInvoices,
            'pendingShareCount' => $pendingShareCount,
            'isStandaloneCard' => true,
            'signedUrls' => $signedUrls ?? [],
        ])
    </div>
</body>
</html>
