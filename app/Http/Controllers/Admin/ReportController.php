<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Customer;
use App\Models\DepositScheme;
use App\Models\User;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService
    ) {}

    /**
     * Get branch restriction for current user.
     * Null means user is Super Admin (unrestricted).
     */
    protected function getRestrictedBranchId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            return null;
        }
        if ($user && $user->isBranchAdmin()) {
            if (! $user->branch_id) {
                abort(403, 'Access denied: No branch assigned to your account.');
            }

            return $user->branch_id;
        }
        if ($user && $user->isAgent()) {
            return $user->agentProfile?->branch_id ?? $user->branch_id;
        }

        return $user ? ($user->branch_id ?? $user->staffProfile?->branch_id) : null;
    }

    /**
     * Get agent restriction for current user (null for non-agent).
     */
    protected function getRestrictedAgentId(): ?int
    {
        $user = auth()->user();
        if ($user && $user->isAgent() && ! $user->isAdmin()) {
            $agent = Agent::where('user_id', $user->id)->first();

            return $agent?->id ?? -1;
        }

        return null;
    }

    /**
     * Helper to load branches and agents accessible to current user for filter dropdowns.
     */
    protected function getFilterOptions(): array
    {
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $branches = $restrictedBranchId === null
            ? Branch::where('is_active', true)->orderBy('name')->get()
            : Branch::where('id', $restrictedBranchId)->get();

        $agentQuery = Agent::normalAgents()->whereIn('status', ['active', 'ACTIVE']);
        if ($restrictedBranchId !== null) {
            $agentQuery->where('branch_id', $restrictedBranchId);
        }
        if ($restrictedAgentId !== null) {
            $agentQuery->where('id', $restrictedAgentId);
        }
        $agents = $agentQuery->orderBy('name')->get();

        $schemes = DepositScheme::where('status', 'ACTIVE')->orderBy('name')->get();
        $careerLevels = CareerLevel::ordered()->get();

        return compact('branches', 'agents', 'schemes', 'careerLevels', 'restrictedBranchId', 'restrictedAgentId');
    }

    /**
     * Wrap full result collections in a single-page paginator when rendering print-all views.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareReportData(array $data, bool $isPrint): array
    {
        if ($isPrint && isset($data['records']) && $data['records'] instanceof Collection) {
            $items = $data['records'];
            $total = $items->count();
            $data['records'] = new LengthAwarePaginator(
                $items,
                $total,
                max(1, $total),
                1,
                [
                    'path' => LengthAwarePaginator::resolveCurrentPath(),
                    'query' => request()->query(),
                ]
            );
        }

        return $data;
    }

    /**
     * Write a CSV row with spreadsheet formula-injection neutralization.
     *
     * @param  resource  $handle
     * @param  array<int, mixed>  $row
     */
    protected function writeSafeCsvRow($handle, array $row): void
    {
        $sanitized = array_map(static function (mixed $cell): mixed {
            if (! is_string($cell) || $cell === '') {
                return $cell;
            }

            $first = $cell[0];
            if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($cell)) {
                return "'".$cell;
            }

            return $cell;
        }, $row);

        fputcsv($handle, $sanitized);
    }

    /**
     * 1. Overview Dashboard
     */
    public function overview(Request $request)
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getOverviewData($filters, $restrictedBranchId, $restrictedAgentId);
        $options = $this->getFilterOptions();

        return view('admin.reports.overview', array_merge($data, $options, [
            'filters' => $filters,
        ]));
    }

    /**
     * 2. Deposit Report
     */
    public function deposits(Request $request)
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'customer_id', 'deposit_scheme_id', 'status', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        $isPrint = $request->boolean('print');

        $data = $this->prepareReportData(
            $this->reportService->getDepositReportData($filters, $restrictedBranchId, $restrictedAgentId, 25, $isPrint),
            $isPrint
        );
        $options = $this->getFilterOptions();

        return view('admin.reports.deposits', array_merge($data, $options, [
            'filters' => $filters,
            'isPrint' => $isPrint,
        ]));
    }

    public function exportDeposits(Request $request): StreamedResponse
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'customer_id', 'deposit_scheme_id', 'status', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getDepositReportData($filters, $restrictedBranchId, $restrictedAgentId, 0, true);
        $records = $data['records'];

        $filename = 'deposit-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Deposit Number',
                'Customer Number',
                'Customer Name',
                'Branch',
                'Agent',
                'Scheme',
                'Amount (INR)',
                'Interest Rate (%)',
                'Start Date',
                'Maturity Date',
                'Status',
            ]);

            foreach ($records as $d) {
                $this->writeSafeCsvRow($handle, [
                    $d->deposit_number,
                    $d->customer?->customer_number ?? '-',
                    $d->customer?->name ?? '-',
                    $d->branch?->name ?? '-',
                    $d->agent?->name ?? 'Direct',
                    $d->scheme?->name ?? '-',
                    number_format((float) $d->amount, 2, '.', ''),
                    $d->interest_rate ?? '0',
                    $d->start_date ? Carbon::parse($d->start_date)->format('Y-m-d') : '-',
                    $d->maturity_date ? Carbon::parse($d->maturity_date)->format('Y-m-d') : '-',
                    $d->status,
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * 3. Commission Report
     */
    public function commissions(Request $request)
    {
        $filters = $request->only(['date_from', 'date_to', 'period', 'branch_id', 'agent_id', 'status', 'allocation_type', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        $isPrint = $request->boolean('print');

        $data = $this->prepareReportData(
            $this->reportService->getCommissionReportData($filters, $restrictedBranchId, $restrictedAgentId, 25, $isPrint),
            $isPrint
        );
        $options = $this->getFilterOptions();

        return view('admin.reports.commissions', array_merge($data, $options, [
            'filters' => $filters,
            'isPrint' => $isPrint,
        ]));
    }

    public function exportCommissions(Request $request): StreamedResponse
    {
        $filters = $request->only(['date_from', 'date_to', 'period', 'branch_id', 'agent_id', 'status', 'allocation_type', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getCommissionReportData($filters, $restrictedBranchId, $restrictedAgentId, 0, true);
        $records = $data['records'];

        $filename = 'commission-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Commission Number',
                'Allocation Type',
                'Is Gap',
                'Recipient Code',
                'Recipient Name',
                'Recipient Rank',
                'Originating Member',
                'Original Commission Rank',
                'Missing Ranks',
                'Customer Name',
                'Source Lead ID',
                'Deposit Number',
                'Payout Year',
                'Collection Number',
                'Base Amount (INR)',
                'Rate (%)',
                'Commission Amount (INR)',
                'Period',
                'Transaction Date',
                'Allocation Reason',
                'Status',
                'Created Date',
            ]);

            foreach ($records as $com) {
                $this->writeSafeCsvRow($handle, [
                    $com->commission_number ?: $com->commission_id,
                    $com->getAllocationTypeLabel(),
                    $com->isGap() ? 'YES' : 'NO',
                    $com->agent?->agent_code ?? '-',
                    $com->agent?->name ?? '-',
                    $com->recipient_rank_name ?? $com->agent?->rank?->name ?? '-',
                    $com->sourceAgent?->name ?? $com->agent?->name ?? '-',
                    $com->getOriginalRankDisplay(),
                    $com->getMissingRanksSummary(),
                    $com->customer?->name ?? '-',
                    $com->lead_id ?? '-',
                    $com->deposit?->deposit_number ?? '-',
                    $com->payout_year ? 'Year '.$com->payout_year : ($com->collection_id ? 'N/A' : 'Year 1'),
                    $com->collection?->collection_number ?? '-',
                    number_format((float) $com->base_amount, 2, '.', ''),
                    number_format((float) ($com->commission_rate ?? $com->rate), 2, '.', ''),
                    number_format((float) $com->commission_amount, 2, '.', ''),
                    $com->period ?? '-',
                    $com->transaction_date ? $com->transaction_date->format('Y-m-d') : ($com->created_at ? $com->created_at->format('Y-m-d') : '-'),
                    $com->allocation_reason ?? '-',
                    $com->status,
                    $com->created_at ? $com->created_at->format('Y-m-d') : '-',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * 5. Agent Performance Report
     */
    public function agentPerformance(Request $request)
    {
        $filters = $request->only(['period', 'branch_id', 'agent_id', 'career_level_id', 'status', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        $isPrint = $request->boolean('print');

        $data = $this->prepareReportData(
            $this->reportService->getAgentPerformanceReportData($filters, $restrictedBranchId, $restrictedAgentId, 25, $isPrint),
            $isPrint
        );
        $options = $this->getFilterOptions();

        return view('admin.reports.agents', array_merge($data, $options, [
            'filters' => $filters,
            'isPrint' => $isPrint,
        ]));
    }

    public function exportAgentPerformance(Request $request): StreamedResponse
    {
        $filters = $request->only(['period', 'branch_id', 'agent_id', 'career_level_id', 'status', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getAgentPerformanceReportData($filters, $restrictedBranchId, $restrictedAgentId, 0, true);
        $records = $data['records'];

        $filename = 'agent-performance-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Agent Code',
                'Agent Name',
                'Branch',
                'Career Level',
                'Active Customers',
                'Total Customers',
                'Deposit Count',
                'Deposit Value (INR)',
                'Collection Count',
                'Collection Value (INR)',
                'Commissions Total (INR)',
                'Performance Score',
            ]);

            foreach ($records as $row) {
                $this->writeSafeCsvRow($handle, [
                    $row['agent']->agent_code,
                    $row['agent']->name,
                    $row['agent']->branch?->name ?? '-',
                    $row['career_level'],
                    $row['active_customers'],
                    $row['total_customers'],
                    $row['deposit_count'],
                    number_format((float) $row['deposit_amount'], 2, '.', ''),
                    $row['collection_count'],
                    number_format((float) $row['collection_amount'], 2, '.', ''),
                    number_format((float) $row['commission_amount'], 2, '.', ''),
                    number_format((float) $row['performance_score'], 2, '.', ''),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * 6. Customer Report
     */
    public function customers(Request $request)
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'status', 'kyc_status', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        $isPrint = $request->boolean('print');

        $data = $this->prepareReportData(
            $this->reportService->getCustomerReportData($filters, $restrictedBranchId, $restrictedAgentId, 25, $isPrint),
            $isPrint
        );
        $options = $this->getFilterOptions();

        return view('admin.reports.customers', array_merge($data, $options, [
            'filters' => $filters,
            'isPrint' => $isPrint,
        ]));
    }

    public function exportCustomers(Request $request): StreamedResponse
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'status', 'kyc_status', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getCustomerReportData($filters, $restrictedBranchId, $restrictedAgentId, 0, true);
        $records = $data['records'];

        $filename = 'customer-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Customer Number',
                'Customer Name',
                'Mobile',
                'Email',
                'Branch',
                'Agent',
                'Status',
                'Active Deposits',
                'Total Deposit Value (INR)',
                'Registered Date',
            ]);

            foreach ($records as $cust) {
                $this->writeSafeCsvRow($handle, [
                    $cust->customer_number,
                    $cust->name,
                    $cust->mobile ?? '-',
                    $cust->email ?? '-',
                    $cust->branch?->name ?? '-',
                    $cust->agent?->name ?? 'Direct',
                    $cust->status,
                    $cust->active_deposits_count ?? 0,
                    number_format((float) ($cust->total_deposits_sum ?? 0), 2, '.', ''),
                    $cust->created_at ? $cust->created_at->format('Y-m-d') : '-',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * 7. Career Report
     */
    public function career(Request $request)
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'status']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        $isPrint = $request->boolean('print');

        $data = $this->prepareReportData(
            $this->reportService->getCareerReportData($filters, $restrictedBranchId, $restrictedAgentId, 25, $isPrint),
            $isPrint
        );
        $options = $this->getFilterOptions();

        return view('admin.reports.career', array_merge($data, $options, [
            'filters' => $filters,
            'isPrint' => $isPrint,
        ]));
    }

    public function exportCareer(Request $request): StreamedResponse
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'status']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getCareerReportData($filters, $restrictedBranchId, $restrictedAgentId, 0, true);
        $records = $data['records'];

        $filename = 'career-promotion-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Request Number',
                'Agent Code',
                'Agent Name',
                'Branch',
                'Current Level',
                'Proposed Level',
                'Period',
                'Status',
                'Request Date',
                'Reviewed Date',
                'Requested By',
                'Reviewed By',
            ]);

            foreach ($records as $req) {
                $this->writeSafeCsvRow($handle, [
                    $req->request_number,
                    $req->agent?->agent_code ?? '-',
                    $req->agent?->name ?? '-',
                    $req->branch?->name ?? '-',
                    $req->currentLevel?->name ?? '-',
                    $req->proposedLevel?->name ?? '-',
                    $req->performance_period ?? '-',
                    $req->status,
                    $req->request_date ? Carbon::parse($req->request_date)->format('Y-m-d') : '-',
                    $req->reviewed_at ? Carbon::parse($req->reviewed_at)->format('Y-m-d') : '-',
                    $req->requester?->name ?? '-',
                    $req->reviewer?->name ?? '-',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * 8. Audit Report
     */
    public function audit(Request $request)
    {
        $filters = $request->only(['date_from', 'date_to', 'user_id', 'event', 'auditable_type', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        $isPrint = $request->boolean('print');

        $data = $this->prepareReportData(
            $this->reportService->getAuditReportData($filters, $restrictedBranchId, $restrictedAgentId, 25, $isPrint),
            $isPrint
        );
        $options = $this->getFilterOptions();

        $users = User::orderBy('name')->get();

        return view('admin.reports.audit', array_merge($data, $options, [
            'filters' => $filters,
            'allUsers' => $users,
            'isPrint' => $isPrint,
        ]));
    }

    public function exportAudit(Request $request): StreamedResponse
    {
        $filters = $request->only(['date_from', 'date_to', 'user_id', 'event', 'auditable_type', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getAuditReportData($filters, $restrictedBranchId, $restrictedAgentId, 0, true);
        $records = $data['records'];

        $filename = 'audit-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Timestamp',
                'User',
                'Event',
                'Target Entity',
                'Entity ID',
                'Description',
                'Financial Amount (INR)',
                'IP Address',
            ]);

            foreach ($records as $log) {
                $this->writeSafeCsvRow($handle, [
                    $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : '-',
                    $log->user_name ?? ($log->user?->name ?? 'System'),
                    $log->event,
                    class_basename($log->auditable_type ?? 'N/A'),
                    $log->auditable_id ?? '-',
                    $log->description,
                    $log->financial_amount !== null ? number_format((float) $log->financial_amount, 2, '.', '') : '-',
                    $log->ip_address ?? '-',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * 9. Share Capital Report
     */
    public function shares(Request $request)
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'holder_type', 'status', 'payment_mode', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();
        $isPrint = $request->boolean('print');

        $data = $this->prepareReportData(
            $this->reportService->getShareReportData($filters, $restrictedBranchId, $restrictedAgentId, 15, $isPrint),
            $isPrint
        );
        $options = $this->getFilterOptions();

        return view('admin.reports.shares', array_merge($data, $options, [
            'filters' => $filters,
            'isPrint' => $isPrint,
        ]));
    }

    public function exportShares(Request $request): StreamedResponse
    {
        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'agent_id', 'holder_type', 'status', 'payment_mode', 'search']);
        $restrictedBranchId = $this->getRestrictedBranchId();
        $restrictedAgentId = $this->getRestrictedAgentId();

        $data = $this->reportService->getShareReportData($filters, $restrictedBranchId, $restrictedAgentId, 0, true);
        $records = $data['records'];

        $filename = 'share-capital-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Transaction #',
                'Share Account #',
                'Holder Type',
                'Holder Code',
                'Holder Name',
                'Branch',
                'Purchase Type',
                'Shares',
                'Share Price (INR)',
                'Amount (INR)',
                'Payment Mode',
                'Payment Reference',
                'Payment Date',
                'Receipt #',
                'Certificate #',
                'Distinctive Shares',
                'Status',
            ]);

            foreach ($records as $tx) {
                $this->writeSafeCsvRow($handle, [
                    $tx->transaction_number,
                    $tx->shareAccount?->share_account_number ?? '-',
                    $tx->holder_type,
                    $tx->holder_code ?: '-',
                    $tx->holder_name,
                    $tx->branch?->name ?? 'Free Field',
                    $tx->purchase_type,
                    (string) $tx->shares_count,
                    number_format((float) $tx->share_price, 2, '.', ''),
                    number_format((float) $tx->amount, 2, '.', ''),
                    $tx->payment_mode,
                    $tx->payment_reference ?? '-',
                    $tx->payment_date ? $tx->payment_date->format('Y-m-d') : '-',
                    $tx->receipt_number ?? '-',
                    $tx->certificate_number ?? '-',
                    $tx->distinctive_range_label ?? '-',
                    $tx->status,
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
