<?php

namespace App\Http\Controllers\Api\Agent;

use App\Models\Deposit;
use App\Models\Lead;
use App\Services\AgentNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController extends BaseAgentApiController
{
    /**
     * Display a paginated listing of leads for the authenticated agent.
     */
    public function index(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        // 1. Auto-sync converted leads that have approved/active deposits
        $leadsToConvert = Lead::where('agent_id', $agent->id)
            ->where('status', '!=', Lead::STATUS_CONVERTED)
            ->whereHas('deposits', function ($q) {
                $q->whereIn('status', [Deposit::STATUS_ACTIVE, Deposit::STATUS_APPROVED, Deposit::STATUS_PENDING_APPROVAL]);
            })
            ->with(['deposits' => fn ($q) => $q->latest('id')])
            ->get();

        foreach ($leadsToConvert as $leadToConvert) {
            $leadToConvert->update([
                'status' => Lead::STATUS_CONVERTED,
                'converted_at' => $leadToConvert->converted_at ?? now(),
            ]);
            try {
                app(AgentNotificationService::class)->notifyLeadConverted($leadToConvert, $leadToConvert->deposits->first());
            } catch (\Throwable $e) {
                Log::warning("API lead auto-convert notification error: {$e->getMessage()}");
            }
        }

        $query = Lead::with(['branch', 'interestedScheme', 'convertedCustomer', 'deposits.scheme'])
            ->where('agent_id', $agent->id);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('status')) {
            $status = $request->status;
            if ($status === 'NOT_INTERESTED') {
                $status = Lead::STATUS_NOT_INTERESTED;
            }
            $query->where('status', $status);
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('scheme_id')) {
            $query->where('interested_scheme_id', $request->scheme_id);
        }

        if ($request->filled('follow_up_filter')) {
            $filter = $request->input('follow_up_filter');
            if ($filter === 'today') {
                $query->whereDate('follow_up_date', today());
            } elseif ($filter === 'upcoming') {
                $query->whereDate('follow_up_date', '>=', today());
            } elseif ($filter === 'overdue') {
                $query->whereDate('follow_up_date', '<', today())
                    ->whereNotIn('status', [Lead::STATUS_CONVERTED, Lead::STATUS_NOT_INTERESTED]);
            }
        }

        // Sorting
        $sort = $request->get('sort', 'latest');
        if ($sort === 'amount_desc') {
            $query->orderBy('expected_amount', 'desc')->orderBy('id', 'desc');
        } elseif ($sort === 'amount_asc') {
            $query->orderBy('expected_amount', 'asc')->orderBy('id', 'desc');
        } elseif ($sort === 'follow_up_asc') {
            $query->orderByRaw('follow_up_date IS NULL, follow_up_date ASC')->orderBy('id', 'desc');
        } elseif ($sort === 'name_asc') {
            $query->orderBy('name', 'asc');
        } else {
            $query->orderBy('id', 'desc');
        }

        $perPage = (int) $request->get('per_page', 15);
        $paginator = $query->paginate($perPage);

        // Pipeline summary metrics
        $newLeads = (int) Lead::where('agent_id', $agent->id)->where('status', Lead::STATUS_NEW)->count();
        $contactedLeads = (int) Lead::where('agent_id', $agent->id)->where('status', Lead::STATUS_CONTACTED)->count();
        $interestedLeads = (int) Lead::where('agent_id', $agent->id)->where('status', Lead::STATUS_INTERESTED)->count();
        $convertedLeads = (int) Lead::where('agent_id', $agent->id)->where('status', Lead::STATUS_CONVERTED)->count();
        $notInterestedLeads = (int) Lead::where('agent_id', $agent->id)->whereIn('status', [Lead::STATUS_NOT_INTERESTED, 'NOT_INTERESTED'])->count();

        $statusCounts = [
            'NEW' => $newLeads,
            'CONTACTED' => $contactedLeads,
            'INTERESTED' => $interestedLeads,
            'CONVERTED' => $convertedLeads,
            'NOT INTERESTED' => $notInterestedLeads,
            'NOT_INTERESTED' => $notInterestedLeads,
        ];

        $overdueCount = (int) Lead::where('agent_id', $agent->id)
            ->whereDate('follow_up_date', '<', today())
            ->whereNotIn('status', [Lead::STATUS_CONVERTED, Lead::STATUS_NOT_INTERESTED, 'NOT_INTERESTED'])
            ->count();

        $pipelineBanner = [
            'total_leads' => (int) Lead::where('agent_id', $agent->id)->count(),
            'new_leads' => $newLeads,
            'contacted_leads' => $contactedLeads,
            'interested_leads' => $interestedLeads,
            'converted_leads' => $convertedLeads,
            'not_interested_leads' => $notInterestedLeads,
            'converted_count' => $convertedLeads,
            'overdue_count' => $overdueCount,
            'status_counts' => $statusCounts,
            'total_pipeline_value' => (float) Lead::where('agent_id', $agent->id)
                ->whereIn('status', [Lead::STATUS_NEW, Lead::STATUS_CONTACTED, Lead::STATUS_INTERESTED])
                ->sum('expected_amount'),
            'converted_value' => (float) Lead::where('agent_id', $agent->id)
                ->where('status', Lead::STATUS_CONVERTED)
                ->sum('expected_amount'),
            'due_today_count' => (int) Lead::where('agent_id', $agent->id)
                ->whereDate('follow_up_date', today())
                ->whereNotIn('status', [Lead::STATUS_CONVERTED, Lead::STATUS_NOT_INTERESTED, 'NOT_INTERESTED'])
                ->count(),
        ];

        return response()->json([
            'pipeline_banner' => $pipelineBanner,
            'data' => $paginator->getCollection()->map(fn ($lead) => $this->formatLead($lead))->values()->all(),
            'meta' => $this->formatPaginationMeta($paginator),
        ]);
    }

    /**
     * Store a newly created lead.
     */
    public function store(Request $request): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $branchRules = $agent->branch_id === null
            ? ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)]
            : ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:500'],
            'branch_id' => $branchRules,
            'interested_scheme_id' => ['nullable', 'integer', 'exists:deposit_schemes,id'],
            'expected_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', Rule::in([
                Lead::STATUS_NEW, Lead::STATUS_CONTACTED, Lead::STATUS_INTERESTED,
                Lead::STATUS_NOT_INTERESTED, 'NOT_INTERESTED',
            ])],
            'follow_up_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $status = $validated['status'] ?? Lead::STATUS_NEW;
        if ($status === 'NOT_INTERESTED') {
            $status = Lead::STATUS_NOT_INTERESTED;
        }

        $lead = new Lead;
        $lead->agent_id = $agent->id;
        $lead->branch_id = ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : (int) $agent->branch_id;
        $lead->name = $validated['name'];
        $lead->mobile = $validated['mobile'];
        $lead->email = $validated['email'] ?? null;
        $lead->address = $this->resolveLeadLocation($validated);
        $lead->interested_scheme_id = $validated['interested_scheme_id'] ?? null;
        $lead->expected_amount = $validated['expected_amount'] ?? 0;
        $lead->status = $status;
        $lead->follow_up_date = $validated['follow_up_date'] ?? null;
        $lead->notes = $validated['notes'] ?? null;
        $lead->created_by = auth()->id();
        $lead->save();

        $formatted = $this->formatLead($lead);

        return response()->json(array_merge([
            'success' => true,
            'message' => 'Lead created successfully.',
            'data' => $formatted,
        ], $formatted), 201);
    }

    /**
     * Display a specific lead.
     */
    public function show($id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $lead = Lead::where('id', $id)
            ->where('agent_id', $agent->id)
            ->firstOrFail();

        $formatted = $this->formatLead($lead);

        return response()->json(array_merge([
            'success' => true,
            'data' => $formatted,
        ], $formatted));
    }

    /**
     * Update an existing lead.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $lead = Lead::where('id', $id)
            ->where('agent_id', $agent->id)
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'mobile' => ['sometimes', 'required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:500'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'interested_scheme_id' => ['nullable', 'integer', 'exists:deposit_schemes,id'],
            'expected_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', Rule::in([
                Lead::STATUS_NEW, Lead::STATUS_CONTACTED, Lead::STATUS_INTERESTED,
                Lead::STATUS_CONVERTED, Lead::STATUS_NOT_INTERESTED, 'NOT_INTERESTED',
            ])],
            'follow_up_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        if (isset($validated['status']) && $validated['status'] === 'NOT_INTERESTED') {
            $validated['status'] = Lead::STATUS_NOT_INTERESTED;
        }

        if ($lead->isConverted() && isset($validated['status']) && $validated['status'] !== Lead::STATUS_CONVERTED) {
            throw ValidationException::withMessages([
                'status' => 'Converted leads cannot be reverted to a non-converted status.',
            ]);
        }

        if (
            array_key_exists('address', $validated)
            || array_key_exists('location', $validated)
            || array_key_exists('city', $validated)
        ) {
            $validated['address'] = $this->resolveLeadLocation($validated);
        }
        unset($validated['city'], $validated['location']);

        $oldStatus = $lead->status;
        $lead->fill($validated);
        if (($validated['status'] ?? null) === Lead::STATUS_CONVERTED && ! $lead->converted_at) {
            $lead->converted_at = now();
        }
        $lead->save();

        if ($oldStatus !== Lead::STATUS_CONVERTED && $lead->status === Lead::STATUS_CONVERTED) {
            try {
                app(AgentNotificationService::class)->notifyLeadConverted($lead);
            } catch (\Throwable $e) {
                Log::warning("API lead update conversion notification error: {$e->getMessage()}");
            }
        }

        $formatted = $this->formatLead($lead->fresh());

        return response()->json(array_merge([
            'success' => true,
            'message' => 'Lead updated successfully.',
            'data' => $formatted,
        ], $formatted));
    }

    /**
     * Quick status update endpoint.
     */
    public function quickStatus(Request $request, $id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $lead = Lead::where('id', $id)
            ->where('agent_id', $agent->id)
            ->firstOrFail();

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                Lead::STATUS_NEW, Lead::STATUS_CONTACTED, Lead::STATUS_INTERESTED,
                Lead::STATUS_CONVERTED, Lead::STATUS_NOT_INTERESTED, 'NOT_INTERESTED',
            ])],
            'notes' => ['nullable', 'string'],
            'note' => ['nullable', 'string'],
            'follow_up_date' => ['nullable', 'date'],
        ]);

        $status = $validated['status'];
        if ($status === 'NOT_INTERESTED') {
            $status = Lead::STATUS_NOT_INTERESTED;
        }

        if ($lead->isConverted() && $status !== Lead::STATUS_CONVERTED) {
            throw ValidationException::withMessages([
                'status' => 'Converted leads cannot be reverted to a non-converted status.',
            ]);
        }

        $oldStatus = $lead->status;
        $lead->status = $status;
        if ($status === Lead::STATUS_CONVERTED && ! $lead->converted_at) {
            $lead->converted_at = now();
        }
        if (array_key_exists('follow_up_date', $validated)) {
            $lead->follow_up_date = $validated['follow_up_date'];
        }
        $noteText = $validated['notes'] ?? $validated['note'] ?? null;
        if (! empty($noteText)) {
            $timestamp = now()->format('d M Y, h:i A');
            $newNote = "[{$timestamp}] {$noteText}";
            $lead->notes = $lead->notes ? "{$lead->notes}\n{$newNote}" : $newNote;
        }
        $lead->save();

        if ($oldStatus !== Lead::STATUS_CONVERTED && $lead->status === Lead::STATUS_CONVERTED) {
            try {
                app(AgentNotificationService::class)->notifyLeadConverted($lead);
            } catch (\Throwable $e) {
                Log::warning("API lead quick-status conversion notification error: {$e->getMessage()}");
            }
        }

        $formatted = $this->formatLead($lead->fresh());

        return response()->json(array_merge([
            'success' => true,
            'message' => "Lead status changed to '{$lead->status}'.",
            'data' => $formatted,
        ], $formatted));
    }

    /**
     * Remove the lead if not converted.
     */
    public function destroy($id): JsonResponse
    {
        $agent = $this->getAuthenticatedAgent();

        $lead = Lead::where('id', $id)
            ->where('agent_id', $agent->id)
            ->firstOrFail();

        if ($lead->status === Lead::STATUS_CONVERTED || $lead->isConverted() || $lead->converted_customer_id !== null || $lead->deposits()->exists()) {
            return response()->json([
                'message' => 'Converted leads cannot be deleted because they are linked to customer or deposit records.',
            ], 422);
        }

        $lead->delete();

        return response()->json([
            'success' => true,
            'message' => 'Lead deleted successfully.',
        ]);
    }

    /**
     * Resolve submitted address, location, or city without falling back to a hardcoded default.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function resolveLeadLocation(array $validated): ?string
    {
        $address = isset($validated['address']) ? trim((string) $validated['address']) : '';
        $location = isset($validated['location']) ? trim((string) $validated['location']) : '';
        $city = isset($validated['city']) ? trim((string) $validated['city']) : '';
        $extra = $location !== '' ? $location : $city;

        if ($address !== '' && $extra !== '' && ! str_contains(mb_strtolower($address), mb_strtolower($extra))) {
            return $address.', '.$extra;
        }

        if ($address !== '') {
            return $address;
        }

        return $extra !== '' ? $extra : null;
    }
}
