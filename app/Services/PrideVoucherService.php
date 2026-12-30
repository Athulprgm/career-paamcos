<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\Deposit;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositSettlement;
use App\Models\PigmiCollection;
use App\Models\ShareTransaction;

/**
 * Builds structured, authorized Pride-style official voucher payloads for printing
 * across Deposits, Settlements/Pre-Closures, Commissions, Collections, and Share Capital.
 */
class PrideVoucherService
{
    /**
     * Build a Pride official voucher payload for a Deposit Account (Receipt or Completed Settlement).
     *
     * @return array<string, mixed>
     */
    public function forDeposit(Deposit $deposit, ?DepositSettlement $settlement = null): array
    {
        $deposit->loadMissing([
            'branch',
            'customer.kyc',
            'agent.rank',
            'scheme',
            'creator',
            'verifier',
            'approver',
            'closer',
            'settlements.ledgerEntries',
            'settlements.requester',
            'settlements.approver',
        ]);

        $resolvedSettlement = $settlement ?? $deposit->settlements->firstWhere('status', DepositSettlement::STATUS_COMPLETED);

        if ($resolvedSettlement !== null) {
            return $this->forSettlement($resolvedSettlement);
        }

        $amount = (float) $deposit->amount;
        $voucherNumber = 'PRIDE-DEP-'.$deposit->deposit_number;

        $lines = [
            [
                'account_head' => 'Member Deposit Capital — '.($deposit->scheme?->name ?? $deposit->deposit_type),
                'narration' => sprintf(
                    'Deposit A/C %s (%s, %s @ %s%% p.a., Maturity: %s)',
                    $deposit->deposit_number,
                    $deposit->deposit_type,
                    $deposit->getFormattedTenure(),
                    number_format((float) $deposit->interest_rate, 2),
                    $deposit->maturity_date?->format('d M Y') ?? 'N/A'
                ),
                'debit' => null,
                'credit' => $amount,
            ],
            [
                'account_head' => 'Cash / Bank Remittance ('.str_replace('_', ' ', (string) ($deposit->payment_mode ?? 'CASH')).')',
                'narration' => $deposit->payment_reference
                    ? 'Remittance received via Ref/UTR: '.$deposit->payment_reference
                    : 'Cash / counter remittance received from member',
                'debit' => $amount,
                'credit' => null,
            ],
        ];

        return [
            'reference_tag' => 'PRIDE AUTHORIZED VOUCHER',
            'voucher_category' => 'DEPOSIT RECEIPT VOUCHER',
            'voucher_type_badge' => 'RECEIPT',
            'voucher_number' => $voucherNumber,
            'voucher_date' => $deposit->deposit_date?->format('d M Y') ?? $deposit->start_date?->format('d M Y') ?? now()->format('d M Y'),
            'status' => str_replace('_', ' ', (string) $deposit->status),
            'branch_name' => $deposit->branch?->name ?? 'Head Office',
            'branch_code' => $deposit->branch?->code ?? 'HO',
            'party_label' => 'Depositor / Member',
            'party_name' => $deposit->customer?->name ?? 'N/A',
            'party_code' => $deposit->customer?->customer_number ?? $deposit->member_code ?? '—',
            'party_mobile' => $deposit->customer?->mobile ?? '—',
            'account_reference_label' => 'Deposit Account #',
            'account_reference' => $deposit->deposit_number,
            'scheme_name' => $deposit->scheme?->name ?? $deposit->deposit_type,
            'payment_mode' => str_replace('_', ' ', (string) ($deposit->payment_mode ?? 'CASH')),
            'payment_reference' => $deposit->payment_reference ?: '—',
            'advisor_name' => $deposit->agent ? ($deposit->agent->name.' ('.$deposit->agent->agent_id.')') : '—',
            'nominee_summary' => $deposit->nominee_name
                ? trim($deposit->nominee_name
                    .($deposit->nominee_relation ? " ({$deposit->nominee_relation})" : '')
                    .($deposit->sanitized_nominee_gender ? ' • '.$deposit->display_nominee_gender : ''))
                : 'Not Registered',
            'lines' => $lines,
            'total_debit' => $amount,
            'total_credit' => $amount,
            'net_amount' => $amount,
            'net_amount_label' => 'Total Receipt Amount',
            'amount_in_words' => CurrencyFormatter::toWords($amount, true).' Only',
            'remarks' => $deposit->notes ?: 'Deposit receipt voucher generated under authorized Pride format.',
            'maker_name' => $deposit->creator?->name ?? 'System',
            'maker_date' => $deposit->created_at?->format('d M Y, h:i A'),
            'checker_name' => $deposit->verifier?->name ?? ($deposit->approver?->name ?? 'Pending Verification'),
            'checker_date' => ($deposit->verified_at ?? $deposit->approved_at)?->format('d M Y, h:i A'),
            'authorizer_name' => $deposit->approver?->name ?? 'Authorized Signatory',
            'authorizer_date' => $deposit->approved_at?->format('d M Y, h:i A'),
            'receiver_label' => 'Depositor / Member Signature',
            'meta_pills' => [
                'Start Date' => $deposit->start_date?->format('d M Y') ?? '—',
                'Maturity Date' => $deposit->maturity_date?->format('d M Y') ?? '—',
                'Projected Maturity' => '₹'.CurrencyFormatter::formatIndianNumber((float) $deposit->maturity_amount, 2),
            ],
        ];
    }

    /**
     * Build a Pride official voucher payload for a Deposit Settlement / Pre-Closure Payout.
     *
     * @return array<string, mixed>
     */
    public function forSettlement(DepositSettlement $settlement): array
    {
        $settlement->loadMissing([
            'deposit.scheme',
            'deposit.agent',
            'deposit.customer',
            'branch',
            'requester',
            'approver',
            'completer',
            'ledgerEntries',
        ]);

        $deposit = $settlement->deposit;
        $lines = [];

        if ($settlement->ledgerEntries->isNotEmpty()) {
            foreach ($settlement->ledgerEntries as $entry) {
                $amt = (float) $entry->amount;
                $lines[] = [
                    'account_head' => $entry->getHeadLabel(),
                    'narration' => $entry->narration,
                    'debit' => $entry->direction === 'DEBIT' ? $amt : null,
                    'credit' => $entry->direction === 'CREDIT' ? $amt : null,
                ];
            }
        } else {
            $lines[] = [
                'account_head' => 'Deposit Principal Payout',
                'narration' => "Principal settlement for Deposit [{$deposit?->deposit_number}]",
                'debit' => (float) $settlement->principal_amount,
                'credit' => null,
            ];
            if ((float) $settlement->gross_interest_amount > 0) {
                $lines[] = [
                    'account_head' => 'Deposit Interest Expense',
                    'narration' => "Interest @ {$settlement->effective_interest_rate}% ({$settlement->elapsed_days} days)",
                    'debit' => (float) $settlement->gross_interest_amount,
                    'credit' => null,
                ];
            }
            if ((float) $settlement->deduction_amount > 0) {
                $lines[] = [
                    'account_head' => 'Premature Closure Deduction Income',
                    'narration' => "Deduction ({$settlement->deduction_percent}%) retained on pre-closure",
                    'debit' => null,
                    'credit' => (float) $settlement->deduction_amount,
                ];
            }
            if ((float) $settlement->unpaid_penalty_deduction > 0) {
                $lines[] = [
                    'account_head' => 'RD Late Installment Penalty Recovery',
                    'narration' => 'Unpaid installment late penalty recovered at closure',
                    'debit' => null,
                    'credit' => (float) $settlement->unpaid_penalty_deduction,
                ];
            }
            $lines[] = [
                'account_head' => 'Cash / Bank Settlement Outflow',
                'narration' => 'Net payout via '.str_replace('_', ' ', (string) $settlement->payment_mode),
                'debit' => null,
                'credit' => (float) $settlement->net_payout_amount,
            ];
        }

        $totalDebit = round(array_sum(array_map(fn (array $l): float => (float) ($l['debit'] ?? 0), $lines)), 2);
        $totalCredit = round(array_sum(array_map(fn (array $l): float => (float) ($l['credit'] ?? 0), $lines)), 2);
        $netAmount = (float) $settlement->net_payout_amount;

        return [
            'reference_tag' => 'PRIDE AUTHORIZED VOUCHER',
            'voucher_category' => $settlement->isPremature()
                ? 'DEPOSIT PRE-CLOSURE SETTLEMENT VOUCHER'
                : 'DEPOSIT MATURITY SETTLEMENT VOUCHER',
            'voucher_type_badge' => 'PAYMENT',
            'voucher_number' => $settlement->voucher_number,
            'voucher_date' => $settlement->closure_date?->format('d M Y') ?? now()->format('d M Y'),
            'status' => str_replace('_', ' ', (string) $settlement->status),
            'branch_name' => $settlement->branch?->name ?? $deposit?->branch?->name ?? 'Head Office',
            'branch_code' => $settlement->branch?->code ?? $deposit?->branch?->code ?? 'HO',
            'party_label' => 'Payee / Depositor',
            'party_name' => $deposit?->customer?->name ?? 'N/A',
            'party_code' => $deposit?->customer?->customer_number ?? $deposit?->member_code ?? '—',
            'party_mobile' => $deposit?->customer?->mobile ?? '—',
            'account_reference_label' => 'Deposit / Settlement #',
            'account_reference' => ($deposit?->deposit_number ?? '—').' / '.$settlement->settlement_number,
            'scheme_name' => $deposit?->scheme?->name ?? $deposit?->deposit_type ?? 'Deposit',
            'payment_mode' => str_replace('_', ' ', (string) ($settlement->payment_mode ?? 'CASH')),
            'payment_reference' => $settlement->payment_reference ?: '—',
            'advisor_name' => $deposit?->agent ? ($deposit->agent->name.' ('.$deposit->agent->agent_id.')') : '—',
            'nominee_summary' => $deposit?->nominee_name ?: 'Not Registered',
            'lines' => $lines,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'net_amount' => $netAmount,
            'net_amount_label' => 'Net Settlement Payout',
            'amount_in_words' => CurrencyFormatter::toWords($netAmount, true).' Only',
            'remarks' => $settlement->remarks ?: ('Settlement type: '.str_replace('_', ' ', (string) $settlement->settlement_type)),
            'maker_name' => $settlement->requester?->name ?? 'System',
            'maker_date' => $settlement->requested_at?->format('d M Y, h:i A'),
            'checker_name' => $settlement->approver?->name ?? 'Pending Approval',
            'checker_date' => $settlement->approved_at?->format('d M Y, h:i A'),
            'authorizer_name' => $settlement->completer?->name ?? $settlement->approver?->name ?? 'Authorized Manager',
            'authorizer_date' => $settlement->completed_at?->format('d M Y, h:i A'),
            'receiver_label' => 'Depositor / Payee Receipt Signature',
            'meta_pills' => [
                'Settlement Type' => str_replace('_', ' ', (string) $settlement->settlement_type),
                'Policy Version' => $settlement->policy_version ? 'v'.$settlement->policy_version : 'Standard',
                'Elapsed Tenure' => $settlement->elapsed_days.' days ('.$settlement->elapsed_months.' mo)',
            ],
        ];
    }

    /**
     * Build a Pride official voucher payload for a Commission Disbursement / Voucher.
     *
     * @return array<string, mixed>
     */
    public function forCommission(Commission $commission): array
    {
        $commission->loadMissing(['agent.rank', 'branch', 'deposit.scheme', 'customer', 'creator', 'approver', 'payer', 'rankAllocations.originalRank']);

        $amount = (float) $commission->calculated_amount;
        $recovered = (float) $commission->clawback_deducted_amount;
        $netAmount = $commission->net_payable_amount;
        $directSummary = ($commission->isDirect() || $commission->isSelfOverride())
            ? $commission->getRankComponentSummary()
            : ['has_dual_components' => false, 'components' => [], 'ranks_summary' => ''];
        $directNarrationSuffix = '';
        if ($directSummary['has_dual_components']) {
            $componentDetails = implode(' + ', array_map(
                fn (array $c): string => match ($c['component_type']) {
                    'facilitator' => 'Facilitator ',
                    'own_rank' => 'Own Rank ',
                    default => '',
                }."R{$c['rank_level']} ".number_format($c['rate'], 3).'% (₹'.CurrencyFormatter::formatIndianNumber($c['allocated_amount'], 2).')',
                $directSummary['components']
            ));
            $prefix = $commission->isSelfOverride() ? 'Override' : 'Cumulative';
            $directNarrationSuffix = count($directSummary['components']) > 2
                ? " [{$prefix} {$directSummary['ranks_summary']}: {$componentDetails}]"
                : " [{$componentDetails}]";
        }

        $lines = [
            [
                'account_head' => 'Agency Mobilization Commission Expense',
                'narration' => sprintf(
                    '%s (%s%% on Base ₹%s)%s — Deposit %s (%s)',
                    $commission->getAllocationTypeLabel(),
                    number_format((float) $commission->rate, 3),
                    CurrencyFormatter::formatIndianNumber((float) $commission->base_amount, 2),
                    $directNarrationSuffix,
                    $commission->deposit?->deposit_number ?? 'N/A',
                    $commission->period ?? '—'
                ),
                'debit' => $amount,
                'credit' => null,
            ],
            [
                'account_head' => 'Cash / Bank Commission Disbursement ('.str_replace('_', ' ', (string) ($commission->payment_method ?? 'PENDING')).')',
                'narration' => $commission->payment_reference
                    ? 'Disbursed via Ref: '.$commission->payment_reference
                    : 'Commission disbursement payable to advisor',
                'debit' => null,
                'credit' => $netAmount,
            ],
        ];

        if ($recovered > 0) {
            $lines[] = [
                'account_head' => 'Commission Clawback Recovery',
                'narration' => 'Earlier commission clawback recovered from this payout',
                'debit' => null,
                'credit' => $recovered,
            ];
        }

        return [
            'reference_tag' => 'PRIDE AUTHORIZED VOUCHER',
            'voucher_category' => 'COMMISSION PAYMENT VOUCHER',
            'voucher_type_badge' => 'PAYMENT',
            'voucher_number' => 'PRIDE-'.$commission->commission_number,
            'voucher_date' => ($commission->payment_date ?? $commission->transaction_date ?? $commission->created_at)?->format('d M Y') ?? now()->format('d M Y'),
            'status' => strtoupper((string) $commission->status),
            'branch_name' => $commission->branch?->name ?? 'Head Office',
            'branch_code' => $commission->branch?->code ?? 'HO',
            'party_label' => 'Payee / Advisor',
            'party_name' => $commission->agent?->name ?? 'N/A',
            'party_code' => $commission->agent?->member_code ?? $commission->agent?->agent_id ?? $commission->member_code ?? '—',
            'party_mobile' => $commission->agent?->phone ?? '—',
            'account_reference_label' => 'Commission Voucher #',
            'account_reference' => $commission->commission_number,
            'scheme_name' => $commission->deposit?->scheme?->name ?? 'Commission',
            'payment_mode' => str_replace('_', ' ', (string) ($commission->payment_method ?? 'PENDING')),
            'payment_reference' => $commission->payment_reference ?: '—',
            'advisor_name' => $commission->agent?->rank?->name ?? 'Advisor',
            'nominee_summary' => 'Customer: '.($commission->customer?->name ?? 'N/A'),
            'lines' => $lines,
            'total_debit' => $amount,
            'total_credit' => $amount,
            'net_amount' => $netAmount,
            'net_amount_label' => 'Net Commission Payable / Paid',
            'amount_in_words' => CurrencyFormatter::toWords($netAmount, true).' Only',
            'remarks' => $commission->payout_remarks ?: $commission->notes ?: $commission->allocation_reason ?: 'Authorized Pride commission disbursement voucher.',
            'maker_name' => $commission->creator?->name ?? 'System',
            'maker_date' => $commission->created_at?->format('d M Y, h:i A'),
            'checker_name' => $commission->approver?->name ?? 'Pending Approval',
            'checker_date' => $commission->approved_at?->format('d M Y, h:i A'),
            'authorizer_name' => $commission->payer?->name ?? $commission->approver?->name ?? 'Authorized Signatory',
            'authorizer_date' => $commission->paid_at?->format('d M Y, h:i A'),
            'receiver_label' => 'Advisor / Payee Signature',
            'meta_pills' => [
                'Commission Type' => strtoupper((string) ($commission->commission_type ?? 'REGULAR')),
                'Payout Year' => 'Year '.($commission->payout_year ?? 1),
                'Period' => (string) ($commission->period ?? '—'),
            ],
        ];
    }

    /**
     * Build a Pride official voucher payload for a Deposit Collection Submission receipt.
     *
     * @return array<string, mixed>
     */
    public function forDepositCollectionSubmission(DepositCollectionSubmission $submission): array
    {
        $submission->loadMissing(['deposit.scheme', 'customer', 'agent', 'branch', 'verifiedBy']);

        $amount = (float) $submission->amount;
        $penalty = (float) ($submission->penalty_amount ?? 0);
        $total = round($amount + $penalty, 2);

        $lines = [
            [
                'account_head' => 'Deposit Installment Collection — '.($submission->scheme?->name ?? 'Deposit'),
                'narration' => "Installment collection [{$submission->collection_number}] for Deposit [{$submission->deposit?->deposit_number}]",
                'debit' => null,
                'credit' => $amount,
            ],
        ];
        if ($penalty > 0) {
            $lines[] = [
                'account_head' => 'RD Late Installment Penalty Income',
                'narration' => 'Late installment penalty collected',
                'debit' => null,
                'credit' => $penalty,
            ];
        }
        $lines[] = [
            'account_head' => 'Cash / UPI Receipt ('.str_replace('_', ' ', (string) $submission->payment_method).')',
            'narration' => $submission->utr_number ? 'UTR / Ref: '.$submission->utr_number : 'Cash collection received',
            'debit' => $total,
            'credit' => null,
        ];

        return [
            'reference_tag' => 'PRIDE AUTHORIZED VOUCHER',
            'voucher_category' => 'DEPOSIT COLLECTION RECEIPT VOUCHER',
            'voucher_type_badge' => 'RECEIPT',
            'voucher_number' => $submission->receipt_number ?: $submission->collection_number,
            'voucher_date' => $submission->collection_date?->format('d M Y') ?? now()->format('d M Y'),
            'status' => strtoupper((string) $submission->status),
            'branch_name' => $submission->branch?->name ?? 'Head Office',
            'branch_code' => $submission->branch?->code ?? 'HO',
            'party_label' => 'Depositor / Member',
            'party_name' => $submission->customer?->name ?? 'N/A',
            'party_code' => $submission->customer?->customer_number ?? '—',
            'party_mobile' => $submission->customer?->mobile ?? '—',
            'account_reference_label' => 'Deposit Account #',
            'account_reference' => $submission->deposit?->deposit_number ?? '—',
            'scheme_name' => $submission->scheme?->name ?? 'Deposit',
            'payment_mode' => str_replace('_', ' ', (string) $submission->payment_method),
            'payment_reference' => $submission->utr_number ?: '—',
            'advisor_name' => $submission->agent ? ($submission->agent->name.' ('.$submission->agent->agent_id.')') : '—',
            'nominee_summary' => 'Collection Mode: '.str_replace('_', ' ', (string) $submission->collection_mode),
            'lines' => $lines,
            'total_debit' => $total,
            'total_credit' => $total,
            'net_amount' => $total,
            'net_amount_label' => 'Total Collected Amount',
            'amount_in_words' => CurrencyFormatter::toWords($total, true).' Only',
            'remarks' => $submission->remarks ?: 'Authorized Pride installment collection voucher.',
            'maker_name' => $submission->agent?->name ?? 'Field Agent',
            'maker_date' => $submission->created_at?->format('d M Y, h:i A'),
            'checker_name' => $submission->verifiedBy?->name ?? 'Pending Verification',
            'checker_date' => $submission->verified_at?->format('d M Y, h:i A'),
            'authorizer_name' => $submission->verifiedBy?->name ?? 'Authorized Cashier',
            'authorizer_date' => $submission->verified_at?->format('d M Y, h:i A'),
            'receiver_label' => 'Depositor / Member Signature',
            'meta_pills' => [
                'Collection #' => $submission->collection_number,
                'Balance Before' => '₹'.CurrencyFormatter::formatIndianNumber((float) ($submission->ledger_before_balance ?? 0), 2),
                'Balance After' => '₹'.CurrencyFormatter::formatIndianNumber((float) ($submission->ledger_after_balance ?? 0), 2),
            ],
        ];
    }

    /**
     * Build a Pride official voucher payload for a Pigmi Collection receipt.
     *
     * @return array<string, mixed>
     */
    public function forPigmiCollection(PigmiCollection $collection): array
    {
        $collection->loadMissing(['customer', 'agent', 'branch', 'pigmiCustomerAccount.deposit', 'verifier']);
        $amount = (float) $collection->amount;

        return [
            'reference_tag' => 'PRIDE AUTHORIZED VOUCHER',
            'voucher_category' => 'DD / PIGMY COLLECTION RECEIPT VOUCHER',
            'voucher_type_badge' => 'RECEIPT',
            'voucher_number' => $collection->receipt_number ?: $collection->collection_number,
            'voucher_date' => $collection->collection_date?->format('d M Y') ?? now()->format('d M Y'),
            'status' => strtoupper((string) $collection->status),
            'branch_name' => $collection->branch?->name ?? 'Head Office',
            'branch_code' => $collection->branch?->code ?? 'HO',
            'party_label' => 'DD / Pigmy Member',
            'party_name' => $collection->customer?->name ?? 'N/A',
            'party_code' => $collection->customer?->customer_number ?? '—',
            'party_mobile' => $collection->customer?->mobile ?? '—',
            'account_reference_label' => 'DD / Pigmy A/C #',
            'account_reference' => $collection->pigmiCustomerAccount?->pigmi_account_number ?? '—',
            'scheme_name' => $collection->pigmiCustomerAccount?->deposit?->scheme?->name ?? 'Daily Deposit / Pigmy (DD)',
            'payment_mode' => $collection->payment_method === 'CASH' ? 'CASH' : 'UPI / BANK QR',
            'payment_reference' => $collection->utr_number ?: '—',
            'advisor_name' => $collection->agent ? ($collection->agent->name.' ('.$collection->agent->agent_id.')') : '—',
            'nominee_summary' => $collection->qr_bank_name ?: 'Pristine Agro Co-operative Society',
            'lines' => [
                [
                    'account_head' => 'Daily Deposit / Pigmy Member Account',
                    'narration' => "Pigmi Collection Deposit [{$collection->collection_number}]",
                    'debit' => null,
                    'credit' => $amount,
                ],
                [
                    'account_head' => $collection->payment_method === 'CASH' ? 'Cash-in-Hand (Collection)' : 'Bank UPI / QR Collection Account',
                    'narration' => 'Reference / UTR: '.($collection->utr_number ?: 'CASH'),
                    'debit' => $amount,
                    'credit' => null,
                ],
            ],
            'total_debit' => $amount,
            'total_credit' => $amount,
            'net_amount' => $amount,
            'net_amount_label' => 'Total Receipt Amount',
            'amount_in_words' => CurrencyFormatter::toWords($amount, true).' Only',
            'remarks' => $collection->remarks ?: 'Official DD / Pigmy Collection Receipt Voucher.',
            'maker_name' => $collection->agent?->name ?? 'Field Agent',
            'maker_date' => $collection->created_at?->format('d M Y, h:i A'),
            'checker_name' => $collection->verifier?->name ?? 'Pending Admin Verification',
            'checker_date' => $collection->verified_at?->format('d M Y, h:i A'),
            'authorizer_name' => $collection->verifier?->name ?? 'Authorized Signatory',
            'authorizer_date' => $collection->verified_at?->format('d M Y, h:i A'),
            'receiver_label' => 'Depositor / Member Signature',
            'meta_pills' => [
                'Collection #' => $collection->collection_number,
                'Balance Before' => '₹'.CurrencyFormatter::formatIndianNumber((float) ($collection->ledger_before_balance ?? 0), 2),
                'Balance After' => '₹'.CurrencyFormatter::formatIndianNumber((float) ($collection->ledger_after_balance ?? 0), 2),
            ],
        ];
    }

    /**
     * Build a Pride official voucher payload for a Share Capital transaction receipt.
     *
     * @return array<string, mixed>
     */
    public function forShareTransaction(ShareTransaction $tx): array
    {
        $tx->loadMissing(['shareAccount', 'agent', 'customer', 'branch', 'creator', 'verifier', 'approver']);
        $amount = (float) $tx->amount;

        return [
            'reference_tag' => 'PRIDE AUTHORIZED VOUCHER',
            'voucher_category' => 'SHARE CAPITAL RECEIPT & INVOICE VOUCHER',
            'voucher_type_badge' => 'RECEIPT',
            'voucher_number' => $tx->receipt_number ?: $tx->transaction_number,
            'voucher_date' => $tx->payment_date?->format('d M Y') ?? now()->format('d M Y'),
            'status' => str_replace('_', ' ', (string) $tx->status),
            'branch_name' => $tx->branch?->name ?? 'Head Office',
            'branch_code' => $tx->branch?->code ?? 'HO',
            'party_label' => 'Shareholder ('.$tx->holder_type.')',
            'party_name' => $tx->holder_name,
            'party_code' => $tx->holder_code,
            'party_mobile' => $tx->shareAccount?->holder_phone ?? '—',
            'account_reference_label' => 'Share Account / Txn #',
            'account_reference' => ($tx->shareAccount?->share_account_number ?? '—').' / '.$tx->transaction_number,
            'scheme_name' => 'Ordinary Equity Share Capital (₹'.number_format((float) $tx->share_price, 2).' / Share)',
            'payment_mode' => str_replace('_', ' ', (string) $tx->payment_mode),
            'payment_reference' => $tx->payment_reference ?: '—',
            'advisor_name' => $tx->purchase_type.' Subscription',
            'nominee_summary' => $tx->certificate_number
                ? "Certificate: {$tx->certificate_number} (Distinctive: {$tx->distinctive_range_label})"
                : 'Certificate pending approval',
            'lines' => [
                [
                    'account_head' => 'Member Share Capital Account',
                    'narration' => number_format($tx->shares_count).' Equity Shares @ ₹'.number_format((float) $tx->share_price, 2)." ({$tx->purchase_type})",
                    'debit' => null,
                    'credit' => $amount,
                ],
                [
                    'account_head' => 'Cash / Bank Receipt ('.str_replace('_', ' ', (string) $tx->payment_mode).')',
                    'narration' => $tx->payment_reference ? 'Ref: '.$tx->payment_reference : 'Share subscription amount received',
                    'debit' => $amount,
                    'credit' => null,
                ],
            ],
            'total_debit' => $amount,
            'total_credit' => $amount,
            'net_amount' => $amount,
            'net_amount_label' => 'Total Share Subscription Received',
            'amount_in_words' => CurrencyFormatter::toWords($amount, true).' Only',
            'remarks' => $tx->remarks ?: 'Authorized Pride share capital receipt voucher.',
            'maker_name' => $tx->creator?->name ?? 'System',
            'maker_date' => $tx->created_at?->format('d M Y, h:i A'),
            'checker_name' => $tx->verifier?->name ?? 'Pending Verification',
            'checker_date' => $tx->verified_at?->format('d M Y, h:i A'),
            'authorizer_name' => $tx->approver?->name ?? 'Authorized Cashier / Officer',
            'authorizer_date' => $tx->approved_at?->format('d M Y, h:i A'),
            'receiver_label' => 'Shareholder Signature',
            'meta_pills' => [
                'Shares' => number_format($tx->shares_count).' Units',
                'Certificate #' => $tx->certificate_number ?: 'Pending',
                'Distinctive #' => $tx->distinctive_range_label ?: 'Pending',
            ],
        ];
    }
}
