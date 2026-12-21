<?php

namespace App\Services;

use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PigmiReportService
{
    /**
     * Build report data according to report type and filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getReportData(string $reportType, array $filters = [], ?int $restrictedBranchId = null, bool $forExport = false): array
    {
        $branchId = $restrictedBranchId ?? (! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null);
        $agentId = ! empty($filters['agent_id']) ? (int) $filters['agent_id'] : null;
        $customerId = ! empty($filters['customer_id']) ? (int) $filters['customer_id'] : null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        $search = ! empty($filters['search']) ? trim((string) $filters['search']) : null;
        $paymentMethod = ! empty($filters['payment_method']) ? PigmiCollection::normalizePaymentMethod((string) $filters['payment_method']) : null;

        return match ($reportType) {
            'daily' => $this->dailyReport($branchId, $agentId, $dateFrom, $dateTo, $paymentMethod),
            'monthly' => $this->monthlyReport($branchId, $agentId, $dateFrom, $dateTo, $paymentMethod),
            'agent_wise' => $this->agentWiseReport($branchId, $agentId, $dateFrom, $dateTo, $paymentMethod),
            'customer_ledger' => $this->customerLedgerReport($branchId, $agentId, $customerId, $search, $forExport),
            'pending' => $this->collectionsListReport(PigmiCollection::STATUS_PENDING, $branchId, $agentId, $customerId, $dateFrom, $dateTo, $search, $forExport, null, $paymentMethod),
            'rejected' => $this->collectionsListReport(PigmiCollection::STATUS_REJECTED, $branchId, $agentId, $customerId, $dateFrom, $dateTo, $search, $forExport, null, $paymentMethod),
            'upi' => $this->collectionsListReport(null, $branchId, $agentId, $customerId, $dateFrom, $dateTo, $search, $forExport, $filters['status'] ?? null, PigmiCollection::PAYMENT_METHOD_UPI_QR),
            'all_transactions' => $this->collectionsListReport(null, $branchId, $agentId, $customerId, $dateFrom, $dateTo, $search, $forExport, $filters['status'] ?? null, $paymentMethod),
            default => $this->dailyReport($branchId, $agentId, $dateFrom, $dateTo, $paymentMethod),
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function dailyReport(?int $branchId, ?int $agentId, ?string $dateFrom, ?string $dateTo, ?string $paymentMethod = null): array
    {
        $query = PigmiCollection::query()
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($agentId, fn (Builder $q) => $q->where('agent_id', $agentId))
            ->when($paymentMethod, fn (Builder $q) => $q->where('payment_method', $paymentMethod))
            ->when($dateFrom, fn (Builder $q) => $q->whereDate('collection_date', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $q) => $q->whereDate('collection_date', '<=', $dateTo));

        $rows = (clone $query)
            ->selectRaw('collection_date,
                COUNT(*) as total_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as verified_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as verified_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as cash_verified_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as upi_verified_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as rejected_amount', [
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_CASH,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_UPI_QR,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_REJECTED,
                PigmiCollection::STATUS_REJECTED,
            ])
            ->groupBy('collection_date')
            ->orderByDesc('collection_date')
            ->get();

        return [
            'title' => 'Daily Pigmi Collection Report',
            'headers' => ['Date', 'Total Txns', 'Verified Txns', 'Cash Verified (INR)', 'UPI Verified (INR)', 'Verified Total (INR)', 'Pending (INR)', 'Rejected (INR)'],
            'rows' => $rows->map(fn ($r): array => [
                $r->collection_date ? (string) $r->collection_date->toDateString() : '-',
                (string) $r->total_count,
                (string) $r->verified_count,
                number_format((float) $r->cash_verified_amount, 2, '.', ''),
                number_format((float) $r->upi_verified_amount, 2, '.', ''),
                number_format((float) $r->verified_amount, 2, '.', ''),
                number_format((float) $r->pending_amount, 2, '.', ''),
                number_format((float) $r->rejected_amount, 2, '.', ''),
            ])->all(),
            'raw' => $rows,
            'summary' => [
                'verified_amount' => (float) $rows->sum('verified_amount'),
                'cash_amount' => (float) $rows->sum('cash_verified_amount'),
                'upi_amount' => (float) $rows->sum('upi_verified_amount'),
                'pending_amount' => (float) $rows->sum('pending_amount'),
                'rejected_amount' => (float) $rows->sum('rejected_amount'),
                'total_count' => (int) $rows->sum('total_count'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function monthlyReport(?int $branchId, ?int $agentId, ?string $dateFrom, ?string $dateTo, ?string $paymentMethod = null): array
    {
        $query = PigmiCollection::query()
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($agentId, fn (Builder $q) => $q->where('agent_id', $agentId))
            ->when($paymentMethod, fn (Builder $q) => $q->where('payment_method', $paymentMethod))
            ->when($dateFrom, fn (Builder $q) => $q->whereDate('collection_date', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $q) => $q->whereDate('collection_date', '<=', $dateTo));

        $rows = (clone $query)
            ->selectRaw("DATE_FORMAT(collection_date, '%Y-%m') as month_key,
                COUNT(*) as total_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as verified_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as verified_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as cash_verified_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as upi_verified_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as rejected_amount", [
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_CASH,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_UPI_QR,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_REJECTED,
                PigmiCollection::STATUS_REJECTED,
            ])
            ->groupBy(DB::raw("DATE_FORMAT(collection_date, '%Y-%m')"))
            ->orderByDesc('month_key')
            ->get();

        return [
            'title' => 'Monthly Pigmi Collection Report',
            'headers' => ['Month', 'Total Txns', 'Verified Txns', 'Cash Verified (INR)', 'UPI Verified (INR)', 'Verified Total (INR)', 'Pending (INR)', 'Rejected (INR)'],
            'rows' => $rows->map(fn ($r): array => [
                (string) $r->month_key,
                (string) $r->total_count,
                (string) $r->verified_count,
                number_format((float) $r->cash_verified_amount, 2, '.', ''),
                number_format((float) $r->upi_verified_amount, 2, '.', ''),
                number_format((float) $r->verified_amount, 2, '.', ''),
                number_format((float) $r->pending_amount, 2, '.', ''),
                number_format((float) $r->rejected_amount, 2, '.', ''),
            ])->all(),
            'raw' => $rows,
            'summary' => [
                'verified_amount' => (float) $rows->sum('verified_amount'),
                'cash_amount' => (float) $rows->sum('cash_verified_amount'),
                'upi_amount' => (float) $rows->sum('upi_verified_amount'),
                'pending_amount' => (float) $rows->sum('pending_amount'),
                'rejected_amount' => (float) $rows->sum('rejected_amount'),
                'total_count' => (int) $rows->sum('total_count'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function agentWiseReport(?int $branchId, ?int $agentId, ?string $dateFrom, ?string $dateTo, ?string $paymentMethod = null): array
    {
        $rows = PigmiCollection::query()
            ->with(['agent:id,name,agent_id,member_code,branch_id', 'agent.branch:id,name'])
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($agentId, fn (Builder $q) => $q->where('agent_id', $agentId))
            ->when($paymentMethod, fn (Builder $q) => $q->where('payment_method', $paymentMethod))
            ->when($dateFrom, fn (Builder $q) => $q->whereDate('collection_date', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $q) => $q->whereDate('collection_date', '<=', $dateTo))
            ->selectRaw('agent_id,
                COUNT(*) as total_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as verified_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as verified_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as cash_verified_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as upi_verified_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as rejected_amount', [
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_CASH,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_UPI_QR,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_REJECTED,
                PigmiCollection::STATUS_REJECTED,
            ])
            ->groupBy('agent_id')
            ->orderByDesc('verified_amount')
            ->get();

        return [
            'title' => 'Agent-Wise Pigmi Collection Report',
            'headers' => ['Agent Code', 'Agent Name', 'Branch', 'Total Txns', 'Verified Txns', 'Cash Verified (INR)', 'UPI Verified (INR)', 'Verified Total (INR)', 'Pending (INR)', 'Rejected Txns'],
            'rows' => $rows->map(fn ($r): array => [
                (string) ($r->agent?->agent_id ?? 'AGT#'.$r->agent_id),
                (string) ($r->agent?->name ?? 'Unknown'),
                (string) ($r->agent?->branch?->name ?? 'Free Field'),
                (string) $r->total_count,
                (string) $r->verified_count,
                number_format((float) $r->cash_verified_amount, 2, '.', ''),
                number_format((float) $r->upi_verified_amount, 2, '.', ''),
                number_format((float) $r->verified_amount, 2, '.', ''),
                number_format((float) $r->pending_amount, 2, '.', ''),
                (string) $r->rejected_count,
            ])->all(),
            'raw' => $rows,
            'summary' => [
                'verified_amount' => (float) $rows->sum('verified_amount'),
                'cash_amount' => (float) $rows->sum('cash_verified_amount'),
                'upi_amount' => (float) $rows->sum('upi_verified_amount'),
                'pending_amount' => (float) $rows->sum('pending_amount'),
                'rejected_amount' => (float) $rows->sum('rejected_amount'),
                'total_count' => (int) $rows->sum('total_count'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function customerLedgerReport(?int $branchId, ?int $agentId, ?int $customerId, ?string $search, bool $forExport): array
    {
        $query = PigmiCustomerAccount::with(['customer', 'assignedAgent', 'branch'])
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($agentId, fn (Builder $q) => $q->where('assigned_agent_id', $agentId))
            ->when($customerId, fn (Builder $q) => $q->where('customer_id', $customerId))
            ->when($search, fn (Builder $q) => $q->search($search))
            ->orderByDesc('total_verified_deposits');

        $records = $forExport ? $query->get() : $query->paginate(20)->withQueryString();
        $collection = $records instanceof Collection ? $records : $records->getCollection();

        $totals = PigmiCustomerAccount::query()
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($agentId, fn (Builder $q) => $q->where('assigned_agent_id', $agentId))
            ->when($customerId, fn (Builder $q) => $q->where('customer_id', $customerId))
            ->when($search, fn (Builder $q) => $q->search($search))
            ->selectRaw('COALESCE(SUM(target_amount), 0) as target_total, COALESCE(SUM(total_verified_deposits), 0) as verified_total, COALESCE(SUM(outstanding_balance), 0) as outstanding_total')
            ->first();

        return [
            'title' => 'Customer-Wise Pigmi Ledger Report',
            'headers' => ['Pigmi A/C #', 'Customer #', 'Customer Name', 'Mobile', 'Assigned Agent', 'Target (INR)', 'Verified Deposits (INR)', 'Outstanding Balance (INR)', 'Last Collection', 'Status'],
            'rows' => $collection->map(fn (PigmiCustomerAccount $acc): array => [
                $acc->pigmi_account_number,
                $acc->customer?->customer_number ?? '-',
                $acc->customer?->name ?? '-',
                $acc->customer?->mobile ?? '-',
                $acc->assignedAgent ? ($acc->assignedAgent->name.' ('.$acc->assignedAgent->agent_id.')') : 'Unassigned',
                number_format((float) $acc->target_amount, 2, '.', ''),
                number_format((float) $acc->total_verified_deposits, 2, '.', ''),
                number_format((float) $acc->outstanding_balance, 2, '.', ''),
                $acc->last_collection_date?->toDateString() ?? '-',
                $acc->status,
            ])->all(),
            'raw' => $records,
            'summary' => [
                'verified_amount' => (float) ($totals?->verified_total ?? 0),
                'pending_amount' => (float) ($totals?->outstanding_total ?? 0),
                'rejected_amount' => 0.0,
                'total_count' => $records instanceof Collection ? $records->count() : $records->total(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function collectionsListReport(
        ?string $forcedStatus,
        ?int $branchId,
        ?int $agentId,
        ?int $customerId,
        ?string $dateFrom,
        ?string $dateTo,
        ?string $search,
        bool $forExport,
        ?string $filterStatus = null,
        ?string $paymentMethod = null
    ): array {
        $effectiveStatus = $forcedStatus ?: ($filterStatus ? strtoupper($filterStatus) : null);

        $query = PigmiCollection::with(['customer', 'agent', 'branch', 'pigmiCustomerAccount', 'verifier'])
            ->when($effectiveStatus, fn (Builder $q) => $q->where('status', $effectiveStatus))
            ->when($paymentMethod, fn (Builder $q) => $q->where('payment_method', $paymentMethod))
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($agentId, fn (Builder $q) => $q->where('agent_id', $agentId))
            ->when($customerId, fn (Builder $q) => $q->where('customer_id', $customerId))
            ->when($dateFrom, fn (Builder $q) => $q->whereDate('collection_date', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $q) => $q->whereDate('collection_date', '<=', $dateTo))
            ->when($search, fn (Builder $q) => $q->search($search))
            ->latest('id');

        $records = $forExport ? $query->get() : $query->paginate(20)->withQueryString();
        $collection = $records instanceof Collection ? $records : $records->getCollection();

        $title = match ($forcedStatus) {
            PigmiCollection::STATUS_PENDING => 'Pending Pigmi Payment Verification Report',
            PigmiCollection::STATUS_REJECTED => 'Rejected Pigmi Transactions Report',
            default => $paymentMethod === PigmiCollection::PAYMENT_METHOD_UPI_QR
                ? 'Pigmi UPI Transactions Report'
                : 'All Pigmi Collection Transactions Report',
        };

        $summaryAgg = PigmiCollection::query()
            ->when($effectiveStatus, fn (Builder $q) => $q->where('status', $effectiveStatus))
            ->when($paymentMethod, fn (Builder $q) => $q->where('payment_method', $paymentMethod))
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($agentId, fn (Builder $q) => $q->where('agent_id', $agentId))
            ->when($customerId, fn (Builder $q) => $q->where('customer_id', $customerId))
            ->when($dateFrom, fn (Builder $q) => $q->whereDate('collection_date', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $q) => $q->whereDate('collection_date', '<=', $dateTo))
            ->when($search, fn (Builder $q) => $q->search($search))
            ->selectRaw('COUNT(*) as total_count,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as verified_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as cash_amount,
                SUM(CASE WHEN status = ? AND payment_method = ? THEN amount ELSE 0 END) as upi_amount,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as rejected_amount', [
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_CASH,
                PigmiCollection::STATUS_VERIFIED,
                PigmiCollection::PAYMENT_METHOD_UPI_QR,
                PigmiCollection::STATUS_PENDING,
                PigmiCollection::STATUS_REJECTED,
            ])
            ->first();

        return [
            'title' => $title,
            'headers' => ['Collection #', 'Receipt #', 'Date', 'Method', 'Customer', 'Agent', 'Ref / UTR', 'UPI ID', 'Amount (INR)', 'Status', 'Reason / Remarks'],
            'rows' => $collection->map(fn (PigmiCollection $c): array => [
                $c->collection_number,
                $c->receipt_number ?? '-',
                $c->collection_date?->toDateString() ?? '-',
                $c->payment_method === PigmiCollection::PAYMENT_METHOD_CASH ? 'Cash' : 'UPI QR',
                $c->customer ? ($c->customer->name.' ('.$c->customer->customer_number.')') : '-',
                $c->agent ? ($c->agent->name.' ('.$c->agent->agent_id.')') : '-',
                $c->utr_number,
                $c->qr_upi_id ?? '-',
                number_format((float) $c->amount, 2, '.', ''),
                $c->status,
                $c->rejection_reason ?? $c->verification_remarks ?? $c->remarks ?? '-',
            ])->all(),
            'raw' => $records,
            'summary' => [
                'verified_amount' => (float) ($summaryAgg?->verified_amount ?? 0),
                'cash_amount' => (float) ($summaryAgg?->cash_amount ?? 0),
                'upi_amount' => (float) ($summaryAgg?->upi_amount ?? 0),
                'pending_amount' => (float) ($summaryAgg?->pending_amount ?? 0),
                'rejected_amount' => (float) ($summaryAgg?->rejected_amount ?? 0),
                'total_count' => (int) ($summaryAgg?->total_count ?? 0),
            ],
        ];
    }
}
