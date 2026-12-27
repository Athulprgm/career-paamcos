<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AgentRank;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AgentRankController extends Controller
{
    /**
     * Protected system rank codes whose identifiers must remain immutable.
     *
     * @var array<int, string>
     */
    private const PROTECTED_SYSTEM_CODES = [
        'DEPUTY_DIRECTOR',
    ];

    public function index(Request $request)
    {
        $query = AgentRank::query();

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $ranks = $query->orderBy('sort_order')->orderBy('name')->paginate(15)->withQueryString();

        return view('superadmin.agent-ranks.index', compact('ranks'));
    }

    public function create()
    {
        return view('superadmin.agent-ranks.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:ranks,name'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
            'minimum_deposit_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (array_key_exists('minimum_deposit_amount', $validated) && $validated['minimum_deposit_amount'] !== null) {
            $validated['minimum_deposit_amount'] = (float) $validated['minimum_deposit_amount'];
            $validated['min_deposit_amount'] = $validated['minimum_deposit_amount'];
        }

        // Auto-assign a unique level (max existing + 1)
        $maxLevel = AgentRank::max('level') ?? 0;
        $validated['level'] = $maxLevel + 1;
        // Generate a sanitized unique code
        $baseCode = Str::upper(Str::slug($validated['name'], '_'));
        if ($baseCode === '') {
            $baseCode = 'RANK_'.$validated['level'];
        }
        $code = $baseCode;
        $suffix = 1;
        while (AgentRank::where('code', $code)->exists()) {
            $code = $baseCode.'_'.$suffix++;
        }
        $validated['code'] = $code;

        $agentRank = AgentRank::create($validated);

        AuditLog::record(
            event: 'agent_rank_created',
            description: "Created agent rank [{$agentRank->name}] ({$agentRank->code}).",
            auditable: $agentRank,
            newValues: $agentRank->only(['name', 'code', 'level', 'sort_order', 'status'])
        );

        return redirect()->route('superadmin.agent-ranks.index')
            ->with('success', 'Agent rank created successfully.');
    }

    public function edit(AgentRank $agentRank)
    {
        return view('superadmin.agent-ranks.edit', compact('agentRank'));
    }

    public function update(Request $request, AgentRank $agentRank)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:ranks,name,'.$agentRank->id],
            'code' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
            'minimum_deposit_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (array_key_exists('minimum_deposit_amount', $validated)) {
            $validated['minimum_deposit_amount'] = $validated['minimum_deposit_amount'] !== null ? (float) $validated['minimum_deposit_amount'] : 0.00;
            $validated['min_deposit_amount'] = $validated['minimum_deposit_amount'];
        }

        // Preserve existing rank code unless an explicit non-protected code update is supplied
        if ($request->filled('code')) {
            $requestedCode = Str::upper(Str::slug((string) $request->input('code'), '_'));
            if ($requestedCode === '') {
                return back()->withErrors(['code' => 'Rank code must contain at least one letter or number.'])->withInput();
            }

            if ($requestedCode !== $agentRank->code) {
                if (in_array(strtoupper((string) $agentRank->code), self::PROTECTED_SYSTEM_CODES, true)) {
                    return back()->withErrors(['code' => "System rank code [{$agentRank->code}] cannot be changed."])->withInput();
                }

                $request->merge(['code' => $requestedCode]);
                $request->validate([
                    'code' => ['required', 'string', 'max:100', Rule::unique('ranks', 'code')->ignore($agentRank->id)],
                ]);
                $validated['code'] = $requestedCode;
            } else {
                $validated['code'] = $agentRank->code;
            }
        } else {
            unset($validated['code']);
        }

        // Keep existing level; level is immutable once set
        unset($validated['level']);

        $oldValues = $agentRank->only(['name', 'code', 'sort_order', 'status', 'minimum_deposit_amount']);
        $agentRank->update($validated);

        AuditLog::record(
            event: 'agent_rank_updated',
            description: "Updated agent rank [{$agentRank->name}].",
            auditable: $agentRank,
            oldValues: $oldValues,
            newValues: $agentRank->only(['name', 'code', 'sort_order', 'status', 'minimum_deposit_amount'])
        );

        return redirect()->route('superadmin.agent-ranks.index')
            ->with('success', 'Agent rank updated successfully.');
    }

    public function destroy(AgentRank $agentRank)
    {
        if (in_array(strtoupper((string) $agentRank->code), self::PROTECTED_SYSTEM_CODES, true)) {
            return redirect()->route('superadmin.agent-ranks.index')
                ->with('error', "Cannot delete protected system rank [{$agentRank->name}] ({$agentRank->code}).");
        }

        $dependencies = $this->findRankDependencies($agentRank->id);
        if (! empty($dependencies)) {
            return redirect()->route('superadmin.agent-ranks.index')
                ->with('error', "Cannot delete agent rank [{$agentRank->name}] because it is referenced by: ".implode(', ', $dependencies).'. Please reassign or remove those records first, or deactivate this rank.');
        }

        try {
            $name = $agentRank->name;
            $oldValues = $agentRank->only(['name', 'code', 'sort_order', 'status']);

            AuditLog::record(
                event: 'agent_rank_deleted',
                description: "Deleted agent rank [{$name}].",
                auditable: $agentRank,
                oldValues: $oldValues
            );

            $agentRank->delete();

            return redirect()->route('superadmin.agent-ranks.index')
                ->with('success', "Agent rank [{$name}] deleted successfully.");
        } catch (\Throwable $e) {
            return redirect()->route('superadmin.agent-ranks.index')
                ->with('error', "Could not delete agent rank [{$agentRank->name}]: {$e->getMessage()}");
        }
    }

    public function toggleStatus(AgentRank $agentRank)
    {
        $newStatus = $agentRank->status === 'active' ? 'inactive' : 'active';
        $agentRank->update(['status' => $newStatus]);

        AuditLog::record(
            event: 'agent_rank_status_toggled',
            description: "Agent rank [{$agentRank->name}] status changed to {$newStatus}.",
            auditable: $agentRank,
            newValues: ['status' => $newStatus]
        );

        return redirect()->back()
            ->with('success', "Agent rank {$newStatus} successfully.");
    }

    /**
     * Identify all database tables referencing the given rank ID.
     *
     * @return list<string>
     */
    protected function findRankDependencies(int $rankId): array
    {
        $checks = [
            ['table' => 'agents', 'columns' => ['rank_id'], 'label' => 'agent profile(s)'],
            ['table' => 'commission_rules', 'columns' => ['rank_id'], 'label' => 'commission rule(s)'],
            ['table' => 'promotion_rules', 'columns' => ['from_rank_id', 'to_rank_id', 'qualifying_rank_id'], 'label' => 'promotion rule(s)'],
            ['table' => 'deposit_scheme_rank_commissions', 'columns' => ['rank_id'], 'label' => 'deposit scheme rank commission(s)'],
            ['table' => 'scheme_commission_rules', 'columns' => ['rank_id'], 'label' => 'scheme commission rule(s)'],
            ['table' => 'agent_rank_targets', 'columns' => ['rank_id'], 'label' => 'agent rank target(s)'],
            ['table' => 'agent_target_assignments', 'columns' => ['rank_id'], 'label' => 'agent target assignment(s)'],
            ['table' => 'promotion_rank_targets', 'columns' => ['from_rank_id', 'to_rank_id'], 'label' => 'promotion rank target(s)'],
            ['table' => 'promotion_requests', 'columns' => ['current_level_id', 'proposed_level_id'], 'label' => 'promotion request(s)'],
            ['table' => 'career_histories', 'columns' => ['previous_level_id', 'new_level_id'], 'label' => 'career history record(s)'],
            ['table' => 'agent_promotions', 'columns' => ['from_rank_id', 'to_rank_id'], 'label' => 'agent promotion record(s)'],
            ['table' => 'agent_promotion_history', 'columns' => ['from_rank_id', 'to_rank_id'], 'label' => 'agent promotion history record(s)'],
            ['table' => 'agent_promotion_progress', 'columns' => ['current_rank_id', 'target_rank_id'], 'label' => 'agent promotion progress record(s)'],
            ['table' => 'promotion_contributions', 'columns' => ['current_rank_id', 'target_rank_id'], 'label' => 'promotion contribution record(s)'],
            ['table' => 'promotion_adjustments', 'columns' => ['target_rank_id'], 'label' => 'promotion adjustment(s)'],
            ['table' => 'promotion_scheme_weightages', 'columns' => ['target_rank_id'], 'label' => 'promotion scheme weightage(s)'],
            ['table' => 'commission_ledgers', 'columns' => ['rank_id', 'original_rank_id'], 'label' => 'commission ledger record(s)'],
            ['table' => 'commission_rank_allocations', 'columns' => ['original_rank_id', 'recipient_rank_id'], 'label' => 'commission rank allocation(s)'],
            ['table' => 'positions', 'columns' => ['rank_id'], 'label' => 'staff position(s)'],
            ['table' => 'ranks', 'columns' => ['parent_rank_id'], 'label' => 'child rank(s)'],
        ];

        $dependencies = [];

        foreach ($checks as $check) {
            $table = $check['table'];
            if (! Schema::hasTable($table)) {
                continue;
            }

            $columns = array_values(array_filter(
                $check['columns'],
                static fn (string $column): bool => Schema::hasColumn($table, $column)
            ));

            if (empty($columns)) {
                continue;
            }

            $exists = DB::table($table)
                ->where(function ($query) use ($columns, $rankId): void {
                    foreach ($columns as $idx => $column) {
                        if ($idx === 0) {
                            $query->where($column, $rankId);
                        } else {
                            $query->orWhere($column, $rankId);
                        }
                    }
                })
                ->exists();

            if ($exists) {
                $dependencies[] = $check['label'];
            }
        }

        return $dependencies;
    }
}
