<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentProfileChangeRequest;
use App\Models\CollectionPayment;
use App\Models\Commission;
use App\Models\CommissionClawback;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositInstallmentPenalty;
use App\Models\DepositSettlement;
use App\Models\FinancialLedgerEntry;
use App\Models\PigmiCollection;
use App\Models\PigmiCustomerAccount;
use App\Models\PromotionRequest;
use App\Models\Setting;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NumberingService
{
    /**
     * Map of entity types to their models and identification columns.
     */
    protected const ENTITY_MAP = [
        'agent' => [
            'model' => Agent::class,
            'columns' => ['agent_id', 'member_code'],
            'default_prefix' => 'PAG',
            'default_digits' => 6,
        ],
        'customer' => [
            'model' => Customer::class,
            'columns' => ['customer_number'],
            'default_prefix' => 'CUST',
            'default_digits' => 6,
        ],
        'deposit' => [
            'model' => Deposit::class,
            'columns' => ['deposit_number', 'deposit_id'],
            'default_prefix' => 'DEP',
            'default_digits' => 6,
        ],
        'collection' => [
            'model' => DepositCollection::class,
            'columns' => ['collection_number'],
            'default_prefix' => 'COL',
            'default_digits' => 6,
        ],
        'commission' => [
            'model' => Commission::class,
            'columns' => ['commission_number', 'commission_id'],
            'default_prefix' => 'COM',
            'default_digits' => 6,
        ],
        'promotion' => [
            'model' => PromotionRequest::class,
            'columns' => ['request_number'],
            'default_prefix' => 'PR',
            'default_digits' => 6,
        ],
        'payment' => [
            'model' => CollectionPayment::class,
            'columns' => ['payment_number'],
            'default_prefix' => 'PAY',
            'default_digits' => 6,
        ],
        'profile_request' => [
            'model' => AgentProfileChangeRequest::class,
            'columns' => ['request_number'],
            'default_prefix' => 'APR',
            'default_digits' => 6,
        ],
        'share_account' => [
            'model' => ShareAccount::class,
            'columns' => ['share_account_number'],
            'default_prefix' => 'SHR',
            'default_digits' => 6,
        ],
        'share_purchase' => [
            'model' => ShareTransaction::class,
            'columns' => ['transaction_number'],
            'default_prefix' => 'SHP',
            'default_digits' => 6,
        ],
        'share_certificate' => [
            'model' => ShareTransaction::class,
            'columns' => ['certificate_number'],
            'default_prefix' => 'SHC',
            'default_digits' => 6,
        ],
        'share_receipt' => [
            'model' => ShareTransaction::class,
            'columns' => ['receipt_number'],
            'default_prefix' => 'SHRCPT',
            'default_digits' => 6,
        ],
        'pigmi_account' => [
            'model' => PigmiCustomerAccount::class,
            'columns' => ['pigmi_account_number'],
            'default_prefix' => 'PGM',
            'default_digits' => 6,
        ],
        'pigmi_collection' => [
            'model' => PigmiCollection::class,
            'columns' => ['collection_number'],
            'default_prefix' => 'PGMC',
            'default_digits' => 6,
        ],
        'pigmi_receipt' => [
            'model' => PigmiCollection::class,
            'columns' => ['receipt_number'],
            'default_prefix' => 'PGRCPT',
            'default_digits' => 6,
        ],
        'settlement' => [
            'model' => DepositSettlement::class,
            'columns' => ['settlement_number'],
            'default_prefix' => 'STL',
            'default_digits' => 6,
        ],
        'voucher' => [
            'model' => DepositSettlement::class,
            'columns' => ['voucher_number'],
            'default_prefix' => 'VCH',
            'default_digits' => 6,
        ],
        'ledger_entry' => [
            'model' => FinancialLedgerEntry::class,
            'columns' => ['entry_number'],
            'default_prefix' => 'LED',
            'default_digits' => 6,
        ],
        'clawback' => [
            'model' => CommissionClawback::class,
            'columns' => ['clawback_number'],
            'default_prefix' => 'CLW',
            'default_digits' => 6,
        ],
        'installment_penalty' => [
            'model' => DepositInstallmentPenalty::class,
            'columns' => ['penalty_number'],
            'default_prefix' => 'PNL',
            'default_digits' => 6,
        ],
    ];

    /**
     * Get list of supported entity types.
     *
     * @return array<string, string>
     */
    public function getSupportedTypes(): array
    {
        return [
            'agent' => 'Agent Member Code',
            'customer' => 'Customer Number',
            'deposit' => 'Deposit Account Number',
            'collection' => 'Collection Receipt Number',
            'commission' => 'Commission Voucher Number',
            'promotion' => 'Promotion Request Number',
            'payment' => 'Collection Payment Number',
            'profile_request' => 'Agent Profile Change Request Number',
            'share_account' => 'Shareholder Account Number',
            'share_purchase' => 'Share Purchase Transaction Number',
            'share_certificate' => 'Digital Share Certificate Number',
            'share_receipt' => 'Share Payment Receipt Number',
            'pigmi_account' => 'Pigmi Customer Account Number',
            'pigmi_collection' => 'Pigmi Collection Submission Number',
            'pigmi_receipt' => 'Pigmi Verified Payment Receipt Number',
            'settlement' => 'Deposit Settlement Number',
            'voucher' => 'Official Pride Voucher Number',
            'ledger_entry' => 'Accounting Sub-Ledger Entry Number',
            'clawback' => 'Commission Clawback Reference Number',
            'installment_penalty' => 'RD Installment Penalty Reference Number',
        ];
    }

    /**
     * Generate the next unique sequential number for an entity type.
     * Thread-safe, transaction-locked, duplicate-preventing.
     */
    public function generateNext(string $type): string
    {
        $type = strtolower(trim($type));
        if ($type === 'agent') {
            return $this->generateAgentId();
        }

        if (! array_key_exists($type, self::ENTITY_MAP)) {
            throw new InvalidArgumentException("Unsupported numbering entity type: {$type}");
        }

        $config = self::ENTITY_MAP[$type];

        return DB::transaction(function () use ($type, $config) {
            // 1. Ensure the sequence setting row exists race-safely, then lock it for update
            $nextKey = "numbering.{$type}_next";
            $nextSetting = Setting::where('key', $nextKey)->lockForUpdate()->first();
            if (! $nextSetting) {
                DB::table('settings')->insertOrIgnore([
                    'key' => $nextKey,
                    'value' => '1',
                    'type' => 'integer',
                    'group' => 'numbering',
                    'description' => "Next sequence counter for {$type}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $nextSetting = Setting::where('key', $nextKey)->lockForUpdate()->first();
            }

            $prefixSetting = Setting::where('key', "numbering.{$type}_prefix")->first();
            $digitsSetting = Setting::where('key', "numbering.{$type}_digits")->first();

            $prefix = strtoupper(trim((string) ($prefixSetting?->value ?? $config['default_prefix'])));
            $digits = max(3, min(12, (int) ($digitsSetting?->value ?? $config['default_digits'])));
            $currentSequence = max(1, (int) ($nextSetting?->value ?? 1));

            // Advance past any directly inserted or legacy numbers sharing the same prefix
            $maxExistingSeq = $this->findMaxSequenceForPrefix($config['model'], $config['columns'], $prefix);
            if ($maxExistingSeq >= $currentSequence) {
                $currentSequence = $maxExistingSeq + 1;
            }

            // 2. Loop until finding an unused unique candidate in the target table
            $candidate = '';
            $found = false;
            $sequence = $currentSequence;

            while (! $found) {
                $candidate = $prefix.str_pad((string) $sequence, $digits, '0', STR_PAD_LEFT);

                // Check collision against database table with row lock
                $exists = $this->candidateExistsInDatabase($config['model'], $config['columns'], $candidate, true, true);

                if (! $exists) {
                    $found = true;
                } else {
                    $sequence++;
                }
            }

            // 3. Increment sequence for future calls
            $nextSequenceValue = $sequence + 1;
            if ($nextSetting) {
                $nextSetting->update(['value' => (string) $nextSequenceValue]);
            } else {
                try {
                    Setting::create([
                        'key' => $nextKey,
                        'value' => (string) $nextSequenceValue,
                        'type' => 'integer',
                        'group' => 'numbering',
                        'description' => "Next sequence counter for {$type}",
                    ]);
                } catch (QueryException) {
                    Setting::where('key', $nextKey)
                        ->lockForUpdate()
                        ->update(['value' => (string) $nextSequenceValue]);
                }
            }

            Setting::clearRuntimeCache();

            return $candidate;
        });
    }

    /**
     * Alias for generateNext to support legacy and convenience calls.
     */
    public function getNext(string $type): string
    {
        return $this->generateNext($type);
    }

    /**
     * Preview what the next generated number will look like without incrementing sequence.
     * Checks database for collisions to ensure the previewed candidate is available.
     */
    public function previewNext(string $type): string
    {
        $type = strtolower(trim($type));
        if ($type === 'agent') {
            return $this->previewAgentId();
        }

        if (! array_key_exists($type, self::ENTITY_MAP)) {
            throw new InvalidArgumentException("Unsupported numbering entity type: {$type}");
        }

        $config = self::ENTITY_MAP[$type];
        $prefix = strtoupper(trim((string) Setting::get("numbering.{$type}_prefix", $config['default_prefix'])));
        $digits = max(3, min(12, (int) Setting::get("numbering.{$type}_digits", $config['default_digits'])));
        $sequence = max(1, (int) Setting::get("numbering.{$type}_next", 1));

        while ($this->candidateExistsInDatabase($config['model'], $config['columns'], $prefix.str_pad((string) $sequence, $digits, '0', STR_PAD_LEFT))) {
            $sequence++;
        }

        return $prefix.str_pad((string) $sequence, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Generate formatted unique Agent ID: PAG + MM + YY + sequence
     *
     * Structure:
     * PA  - PAAMCOS Short PA
     * AG  - Agent Short AG
     * 2 A - Convert To Single A -> PAG
     * MM  - join month (2 digits, e.g. 11)
     * YY  - join year (2 digits, e.g. 26)
     * Seq - 1 is reserved for Super Admin; regular agents start from 2 (2, 3, 4...)
     *
     * Example: PAG11261 (Super Admin), PAG11262 (First regular agent)
     */
    public function generateAgentId(?string $name = null, CarbonInterface|string|null $joiningDate = null, bool $isSuperAdmin = false): string
    {
        $prefix = $this->buildAgentPrefix($name, $joiningDate);
        $startSeq = $isSuperAdmin ? 1 : 2;

        $execute = function () use ($prefix, $startSeq): string {
            return DB::transaction(function () use ($prefix, $startSeq): string {
                $seq = $startSeq;
                $found = false;
                $candidate = '';

                while (! $found) {
                    $candidate = $prefix.$seq;
                    $exists = $this->candidateExistsInDatabase(Agent::class, ['agent_id', 'member_code'], $candidate, false);
                    if (! $exists) {
                        $found = true;
                    } else {
                        $seq++;
                    }
                }

                Agent::releaseTrashedUniqueConflicts($candidate);

                return $candidate;
            });
        };

        try {
            return Cache::lock("numbering:agent:{$prefix}", 5)->block(5, $execute);
        } catch (\BadMethodCallException) {
            return $execute();
        }
    }

    /**
     * Preview formatted unique Agent ID: PAG + MM + YY + sequence
     */
    public function previewAgentId(?string $name = null, CarbonInterface|string|null $joiningDate = null, bool $isSuperAdmin = false): string
    {
        $prefix = $this->buildAgentPrefix($name, $joiningDate);
        $seq = $isSuperAdmin ? 1 : 2;

        while ($this->candidateExistsInDatabase(Agent::class, ['agent_id', 'member_code'], $prefix.$seq, false)) {
            $seq++;
        }

        return $prefix.$seq;
    }

    /**
     * Build prefix for Agent ID: PAG + MM + YY
     *
     * Structure:
     * PA  - PAAMCOS Short PA
     * AG  - Agent Short AG
     * 2 A - Convert To Single A -> PAG
     * MM  - join month (2 digits, e.g. 11)
     * YY  - join year (2 digits, e.g. 26)
     */
    public function buildAgentPrefix(?string $name = null, CarbonInterface|string|null $joiningDate = null): string
    {
        try {
            $date = $joiningDate ? Carbon::parse($joiningDate) : now();
        } catch (\Throwable) {
            $date = now();
        }

        $month = $date->format('m');
        $year = $date->format('y');

        return 'PAG'.$month.$year;
    }

    /**
     * Record usage of a manual or assigned number to ensure sequence settings remain ahead.
     */
    public function recordUsage(string $type, string $number): void
    {
        $type = strtolower(trim($type));
        if ($type === 'agent' || ! array_key_exists($type, self::ENTITY_MAP)) {
            return;
        }

        $config = self::ENTITY_MAP[$type];
        $prefix = strtoupper(trim((string) Setting::get("numbering.{$type}_prefix", $config['default_prefix'])));

        $cleanNumber = strtoupper(trim($number));
        if (str_starts_with($cleanNumber, $prefix)) {
            $numPart = substr($cleanNumber, strlen($prefix));
            if (ctype_digit($numPart)) {
                $usedSeq = (int) $numPart;
                $currentNext = max(1, (int) Setting::get("numbering.{$type}_next", 1));
                if ($usedSeq >= $currentNext) {
                    Setting::set("numbering.{$type}_next", $usedSeq + 1, 'integer', 'numbering');
                }
            }
        }
    }

    /**
     * Update configuration for an entity type.
     */
    public function configure(string $type, string $prefix, int $digits, int $startingSequence): void
    {
        $type = strtolower(trim($type));
        if (! array_key_exists($type, self::ENTITY_MAP)) {
            throw new InvalidArgumentException("Unsupported numbering entity type: {$type}");
        }

        $cleanPrefix = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $prefix));
        $cleanDigits = max(3, min(12, $digits));
        $cleanSequence = max(1, $startingSequence);

        Setting::set("numbering.{$type}_prefix", $cleanPrefix, 'string', 'numbering');
        Setting::set("numbering.{$type}_digits", $cleanDigits, 'integer', 'numbering');
        Setting::set("numbering.{$type}_next", $cleanSequence, 'integer', 'numbering');
    }

    /**
     * Find the highest numeric suffix currently in use for a given prefix to guard against
     * counter drift after manual inserts, imports, or partial rollbacks.
     *
     * @param  class-string  $modelClass
     * @param  string[]  $columns
     */
    protected function findMaxSequenceForPrefix(string $modelClass, array $columns, string $prefix): int
    {
        $prefixLen = strlen($prefix);
        $max = 0;

        foreach ($columns as $col) {
            $query = $modelClass::query();
            if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
                $query->withTrashed();
            }

            $values = $query->whereNotNull($col)
                ->where($col, 'like', $prefix.'%')
                ->lockForUpdate()
                ->pluck($col);

            foreach ($values as $value) {
                $clean = strtoupper(trim((string) $value));
                if (! str_starts_with($clean, $prefix)) {
                    continue;
                }
                $suffix = substr($clean, $prefixLen);
                if ($suffix !== '' && ctype_digit($suffix)) {
                    $num = (int) $suffix;
                    if ($num > $max) {
                        $max = $num;
                    }
                }
            }
        }

        return $max;
    }

    /**
     * Helper to check if candidate number exists in target model.
     *
     * @param  class-string  $modelClass
     * @param  string[]  $columns
     */
    protected function candidateExistsInDatabase(
        string $modelClass,
        array $columns,
        string $candidate,
        bool $includeTrashed = true,
        bool $lockForUpdate = false
    ): bool {
        $query = $modelClass::query();

        // Include soft-deleted records if supported by model and requested
        if ($includeTrashed && in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
            $query->withTrashed();
        }

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $query->where(function ($sub) use ($columns, $candidate) {
            foreach ($columns as $index => $col) {
                if ($index === 0) {
                    $sub->where($col, $candidate);
                } else {
                    $sub->orWhere($col, $candidate);
                }
            }
        });

        return $query->exists();
    }
}
