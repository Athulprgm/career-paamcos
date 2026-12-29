<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositScheme;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RdDepositsMappingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branchId = 34550;
        if (! Branch::where('id', $branchId)->exists()) {
            $branchId = (int) (Branch::query()->value('id') ?? 0);
            if ($branchId === 0) {
                throw new RuntimeException('No branch found. Please seed branches first.');
            }
        }

        $scheme = DepositScheme::query()
            ->where('code', 'RD1Y')
            ->whereNull('deleted_at')
            ->first()
            ?? DepositScheme::query()
                ->where('scheme_type', 'RD')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first();

        if (! $scheme) {
            throw new RuntimeException('No active RD deposit scheme found. Please seed deposit schemes first.');
        }

        $creatorId = User::where('id', 9)->value('id') ?? User::query()->value('id');
        $fallbackAgentId = Agent::where('id', 42850)->value('id') ?? Agent::query()->value('id');

        if (! $fallbackAgentId) {
            throw new RuntimeException('No agents found. Please seed agents first.');
        }

        $rows = [
            ['deposit_pk' => 207, 'deposit_number' => 'DEP000011', 'member_code' => 'CUST000010', 'customer_name' => 'Vinodini P', 'old_agent_id' => 59967, 'proposed_agent_id' => 59968, 'apply_ok' => 1],
            ['deposit_pk' => 208, 'deposit_number' => 'DEP000012', 'member_code' => 'CUST000011', 'customer_name' => 'Asha H S', 'old_agent_id' => 59968, 'proposed_agent_id' => 59980, 'apply_ok' => 1],
            ['deposit_pk' => 209, 'deposit_number' => 'DEP000013', 'member_code' => 'CUST000012', 'customer_name' => 'Asharaf', 'old_agent_id' => 59972, 'proposed_agent_id' => 59967, 'apply_ok' => 0],
            ['deposit_pk' => 210, 'deposit_number' => 'DEP000014', 'member_code' => 'CUST000013', 'customer_name' => 'Manjunatha Shenoy K P', 'old_agent_id' => 59963, 'proposed_agent_id' => 59961, 'apply_ok' => 1],
            ['deposit_pk' => 211, 'deposit_number' => 'DEP000015', 'member_code' => 'CUST000014', 'customer_name' => 'Venkatesh Shenoy K', 'old_agent_id' => 42850, 'proposed_agent_id' => 59962, 'apply_ok' => 1],
            ['deposit_pk' => 212, 'deposit_number' => 'DEP000016', 'member_code' => 'CUST000015', 'customer_name' => 'Sumi M', 'old_agent_id' => 59965, 'proposed_agent_id' => 59966, 'apply_ok' => 1],
            ['deposit_pk' => 213, 'deposit_number' => 'DEP000017', 'member_code' => 'CUST000016', 'customer_name' => 'Priya C', 'old_agent_id' => 42850, 'proposed_agent_id' => 59981, 'apply_ok' => 1],
            ['deposit_pk' => 215, 'deposit_number' => 'DEP000019', 'member_code' => 'CUST000018', 'customer_name' => 'Sathyabhama Shenoy K', 'old_agent_id' => 59962, 'proposed_agent_id' => 59970, 'apply_ok' => 1],
            ['deposit_pk' => 216, 'deposit_number' => 'DEP000020', 'member_code' => 'CUST000019', 'customer_name' => 'Shyam Kumar P G', 'old_agent_id' => 59980, 'proposed_agent_id' => 59990, 'apply_ok' => 1],
            ['deposit_pk' => 217, 'deposit_number' => 'DEP000021', 'member_code' => 'CUST000020', 'customer_name' => 'Sreeja M', 'old_agent_id' => 59970, 'proposed_agent_id' => 59963, 'apply_ok' => 1],
            ['deposit_pk' => 218, 'deposit_number' => 'DEP000022', 'member_code' => 'CUST000021', 'customer_name' => 'Shaji R K', 'old_agent_id' => 59963, 'proposed_agent_id' => 59969, 'apply_ok' => 1],
            ['deposit_pk' => 219, 'deposit_number' => 'DEP000023', 'member_code' => 'CUST000017', 'customer_name' => 'Nisha Kumari K', 'old_agent_id' => 59963, 'proposed_agent_id' => 59973, 'apply_ok' => 1],
            ['deposit_pk' => 220, 'deposit_number' => 'DEP000024', 'member_code' => 'CUST000022', 'customer_name' => 'Nisha K', 'old_agent_id' => 59962, 'proposed_agent_id' => 59974, 'apply_ok' => 1],
            ['deposit_pk' => 221, 'deposit_number' => 'DEP000025', 'member_code' => 'CUST000023', 'customer_name' => 'Rajesh', 'old_agent_id' => 59969, 'proposed_agent_id' => 59971, 'apply_ok' => 1],
            ['deposit_pk' => 222, 'deposit_number' => 'DEP000026', 'member_code' => 'CUST000024', 'customer_name' => 'Sindhu P', 'old_agent_id' => 59983, 'proposed_agent_id' => 59989, 'apply_ok' => 1],
            ['deposit_pk' => 223, 'deposit_number' => 'DEP000027', 'member_code' => 'CUST000025', 'customer_name' => 'Soumya A V', 'old_agent_id' => 59986, 'proposed_agent_id' => 59964, 'apply_ok' => 1],
            ['deposit_pk' => 224, 'deposit_number' => 'DEP000028', 'member_code' => 'CUST000026', 'customer_name' => 'Sajitha Manoj', 'old_agent_id' => 59983, 'proposed_agent_id' => 59992, 'apply_ok' => 1],
            ['deposit_pk' => 225, 'deposit_number' => 'DEP000029', 'member_code' => 'CUST000027', 'customer_name' => 'Keshava K', 'old_agent_id' => 59977, 'proposed_agent_id' => 59975, 'apply_ok' => 1],
            ['deposit_pk' => 226, 'deposit_number' => 'DEP000030', 'member_code' => 'CUST000028', 'customer_name' => 'Sumathi', 'old_agent_id' => 59989, 'proposed_agent_id' => null, 'apply_ok' => 0],
            ['deposit_pk' => 227, 'deposit_number' => 'DEP000031', 'member_code' => 'CUST000029', 'customer_name' => 'Ramya A V', 'old_agent_id' => 59964, 'proposed_agent_id' => null, 'apply_ok' => 0],
            ['deposit_pk' => 228, 'deposit_number' => 'DEP000032', 'member_code' => 'CUST000030', 'customer_name' => 'Arun Kumar H R', 'old_agent_id' => 59961, 'proposed_agent_id' => 59979, 'apply_ok' => 1],
            ['deposit_pk' => 229, 'deposit_number' => 'DEP000033', 'member_code' => 'CUST000031', 'customer_name' => 'Surendran U', 'old_agent_id' => 42850, 'proposed_agent_id' => 59996, 'apply_ok' => 1],
            ['deposit_pk' => 230, 'deposit_number' => 'DEP000034', 'member_code' => 'CUST000032', 'customer_name' => 'Suseela', 'old_agent_id' => 59963, 'proposed_agent_id' => 59993, 'apply_ok' => 1],
            ['deposit_pk' => 231, 'deposit_number' => 'DEP000035', 'member_code' => 'CUST000033', 'customer_name' => 'Nalinakshi', 'old_agent_id' => 59982, 'proposed_agent_id' => 59984, 'apply_ok' => 1],
            ['deposit_pk' => 232, 'deposit_number' => 'DEP000036', 'member_code' => 'CUST000034', 'customer_name' => 'Varghese V J', 'old_agent_id' => 42850, 'proposed_agent_id' => 59965, 'apply_ok' => 1],
            ['deposit_pk' => 233, 'deposit_number' => 'DEP000037', 'member_code' => 'CUST000035', 'customer_name' => 'Kanchana Naikap', 'old_agent_id' => 42850, 'proposed_agent_id' => 59982, 'apply_ok' => 1],
            ['deposit_pk' => 234, 'deposit_number' => 'DEP000038', 'member_code' => 'CUST000036', 'customer_name' => 'Chandrakantha P', 'old_agent_id' => 59990, 'proposed_agent_id' => 59991, 'apply_ok' => 1],
            ['deposit_pk' => 235, 'deposit_number' => 'DEP000039', 'member_code' => 'CUST000037', 'customer_name' => 'Shivaram', 'old_agent_id' => 42850, 'proposed_agent_id' => 59977, 'apply_ok' => 1],
            ['deposit_pk' => 236, 'deposit_number' => 'DEP000040', 'member_code' => 'CUST000038', 'customer_name' => 'Ashoka Kumara S', 'old_agent_id' => 59984, 'proposed_agent_id' => 59985, 'apply_ok' => 1],
            ['deposit_pk' => 237, 'deposit_number' => 'DEP000041', 'member_code' => 'CUST000039', 'customer_name' => 'Anju P', 'old_agent_id' => 59968, 'proposed_agent_id' => 59983, 'apply_ok' => 1],
            ['deposit_pk' => 238, 'deposit_number' => 'DEP000042', 'member_code' => 'CUST000040', 'customer_name' => 'Kunhunni K', 'old_agent_id' => 59961, 'proposed_agent_id' => 59976, 'apply_ok' => 0],
            ['deposit_pk' => 239, 'deposit_number' => 'DEP000043', 'member_code' => 'CUST000003', 'customer_name' => 'Anil Kumar', 'old_agent_id' => 59971, 'proposed_agent_id' => 59978, 'apply_ok' => 1],
            ['deposit_pk' => 240, 'deposit_number' => 'DEP000044', 'member_code' => 'CUST000041', 'customer_name' => 'Sreeja', 'old_agent_id' => 59963, 'proposed_agent_id' => 59963, 'apply_ok' => 0],
        ];

        $amount = 1000.00;
        $tenure = (int) $scheme->tenure;
        $tenureUnit = (string) $scheme->tenure_unit;
        $interestRate = (float) $scheme->interest_rate;
        $collectionFrequency = (string) ($scheme->collection_frequency ?: 'MONTHLY');
        $payoutFrequency = (string) ($scheme->interest_payout_frequency ?: Deposit::PAYOUT_AT_MATURITY);

        $startDate = Carbon::create(2026, 12, 1);
        $maturityDate = $tenureUnit === 'YEARS'
            ? $startDate->copy()->addYearsNoOverflow($tenure)
            : $startDate->copy()->addMonthsNoOverflow($tenure);

        $maturityAmount = Deposit::calculateMaturityAmount(
            $amount,
            $interestRate,
            $tenure,
            $tenureUnit,
            'RD',
            $collectionFrequency,
            isDouble: false,
            payoutFrequency: $payoutFrequency,
        );

        $now = now();
        $seededCount = 0;

        DB::transaction(function () use (
            $rows,
            $branchId,
            $scheme,
            $creatorId,
            $fallbackAgentId,
            $amount,
            $tenure,
            $tenureUnit,
            $interestRate,
            $collectionFrequency,
            $payoutFrequency,
            $startDate,
            $maturityDate,
            $maturityAmount,
            $now,
            &$seededCount
        ): void {
            $agentIds = Agent::query()->pluck('id')->all();
            $validAgentIds = array_flip($agentIds);

            foreach ($rows as $row) {
                $targetAgentId = $row['apply_ok'] === 1 && $row['proposed_agent_id'] !== null
                    ? $row['proposed_agent_id']
                    : $row['old_agent_id'];

                $agentId = isset($validAgentIds[$targetAgentId])
                    ? $targetAgentId
                    : $fallbackAgentId;

                $customer = $this->resolveCustomer(
                    $row['member_code'],
                    $row['customer_name'],
                    $branchId,
                    $agentId,
                    $creatorId,
                    $now
                );

                if ($customer->id !== 331 && (int) $customer->agent_id !== (int) $agentId) {
                    DB::table('customers')
                        ->where('id', $customer->id)
                        ->update([
                            'agent_id' => $agentId,
                            'updated_at' => $now,
                        ]);
                }

                DB::table('deposits')->updateOrInsert(
                    ['deposit_number' => $row['deposit_number']],
                    [
                        'id' => $row['deposit_pk'],
                        'deposit_id' => $row['deposit_number'],
                        'customer_id' => $customer->id,
                        'member_code' => $row['member_code'],
                        'agent_id' => $agentId,
                        'branch_id' => $branchId,
                        'deposit_scheme_id' => $scheme->id,
                        'deposit_type' => 'RD',
                        'amount' => $amount,
                        'start_date' => $startDate->toDateString(),
                        'deposit_date' => $startDate->toDateString(),
                        'tenure' => $tenure,
                        'tenure_unit' => $tenureUnit,
                        'collection_frequency' => $collectionFrequency,
                        'interest_rate' => $interestRate,
                        'is_double' => 0,
                        'is_senior_citizen' => 0,
                        'maturity_date' => $maturityDate->toDateString(),
                        'maturity_amount' => $maturityAmount,
                        'payment_mode' => Deposit::PAYMENT_MODE_CASH,
                        'status' => Deposit::STATUS_ACTIVE,
                        'auto_renewal' => Deposit::AUTO_RENEWAL_NONE,
                        'payout_frequency' => $payoutFrequency,
                        'created_by' => $creatorId,
                        'approved_by' => $creatorId,
                        'approved_at' => $now,
                        'activated_at' => $now,
                        'notes' => sprintf(
                            'Local seed from RD agent mapping SQL (apply_ok=%d, proposed_agent_id=%s).',
                            $row['apply_ok'],
                            $row['proposed_agent_id'] ?? 'NULL'
                        ),
                        'created_at' => $now,
                        'updated_at' => $now,
                        'deleted_at' => null,
                    ]
                );

                $seededCount++;
            }
        });

        $this->command?->info("Seeded {$seededCount} RD deposit records into local database.");
    }

    /**
     * Reuse matching customer or create a non-colliding customer record.
     */
    private function resolveCustomer(
        string $memberCode,
        string $customerName,
        int $branchId,
        int $agentId,
        ?int $creatorId,
        Carbon $now
    ): Customer {
        $existingExact = Customer::query()
            ->where('customer_number', $memberCode)
            ->first();

        if ($existingExact && strcasecmp(trim($existingExact->name), trim($customerName)) === 0) {
            return $existingExact;
        }

        $safeCustomerNumber = $existingExact
            ? 'CUST-RD-'.substr($memberCode, -4)
            : $memberCode;

        $customer = Customer::query()
            ->where('customer_number', $safeCustomerNumber)
            ->first();

        if ($customer) {
            return $customer;
        }

        $id = DB::table('customers')->insertGetId([
            'customer_number' => $safeCustomerNumber,
            'name' => $customerName,
            'customer_type' => 'individual',
            'branch_id' => $branchId,
            'agent_id' => $agentId,
            'status' => 'ACTIVE',
            'created_by' => $creatorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return Customer::query()->findOrFail($id);
    }
}
