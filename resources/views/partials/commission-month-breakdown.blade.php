@php
    use App\Enums\PaymentFrequency;
    use App\Models\Commission;
    use App\Services\CommissionService;

    $resolvedDeposit = $deposit ?? $commissions->first()?->deposit;
    $resolvedScheme = $resolvedDeposit?->scheme;
    $showAgentColumn = $showAgentColumn ?? true;
    $showActionLink = $showActionLink ?? true;
    $compact = $compact ?? false;

    $sortedComms = $commissions->sortBy([
        ['payout_year', 'asc'],
        ['period', 'asc'],
        [fn ($c) => $c->isDirect() ? 0 : 1, 'asc'],
        [fn ($c) => $c->recipient_rank_level ?? $c->agent?->careerLevel?->level ?? ($c->isGap() ? 99 : 50), 'asc'],
        ['is_gap', 'asc'],
        ['id', 'asc'],
    ])->values();

    $activeComms = $sortedComms->reject(fn ($c) => $c->status === Commission::STATUS_REJECTED);
    $spotComms = $activeComms->filter(fn ($c) => $c->isSpot());
    $regularComms = $activeComms->filter(fn ($c) => ! $c->isSpot());
    $gapComms = $activeComms->filter(fn ($c) => $c->isGap());
    $directComms = $activeComms->filter(fn ($c) => $c->isDirect());

    $spotTotal = (float) $spotComms->sum('calculated_amount');
    $regularTotal = (float) $regularComms->sum('calculated_amount');
    $gapTotal = 0.0;
    foreach ($gapComms as $gc) {
        $gcSummary = $gc->getGapComponentSummary();
        $gapTotal += $gcSummary['has_own'] ? $gcSummary['gap_amount'] : (float) $gc->calculated_amount;
    }
    $directTotal = (float) $directComms->sum('calculated_amount');
    $grandTotal = (float) $activeComms->sum('calculated_amount');

    $paymentFreq = $resolvedScheme?->getPaymentFrequency() ?? PaymentFrequency::OneTime;
    $payoutFreq = $resolvedScheme?->getCommissionPayoutFrequency() ?? PaymentFrequency::OneTime;
    $isKsp = (bool) ($resolvedScheme?->isKsp() ?? false);
    $groupedByYear = $sortedComms->groupBy(fn ($c) => (int) ($c->payout_year ?? 1));
    $isMonthlySchedule = ! $isKsp && ($paymentFreq === PaymentFrequency::Monthly || $payoutFreq === PaymentFrequency::Monthly);
    $isYearlySchedule = $isKsp || $paymentFreq === PaymentFrequency::Yearly || ($paymentFreq === PaymentFrequency::OneTime && ($payoutFreq === PaymentFrequency::Yearly || $groupedByYear->count() > 1));

    $scheduleModeLabel = $isMonthlySchedule
        ? 'Monthly Commission Schedule (Month-Based)'
        : ($isYearlySchedule ? 'Yearly Commission Schedule (No Monthly)' : 'One-Time Commission');

    $spotUniqueMonths = $spotComms->pluck('period')->filter()->unique()->count();
    $regularUniqueMonths = $regularComms->pluck('period')->filter()->unique()->count();
@endphp

@if($sortedComms->isNotEmpty())
<div class="commission-schedule-breakdown">
    {{-- High-Level Spot vs Regular & Schedule Summary Strip --}}
    <div class="row g-2 mb-3">
        <div class="col-12 col-sm-3">
            <div class="p-2 px-3 border rounded-2 h-100" style="background: var(--surface-subtle, #f8faf9); border-color: var(--border-color, #e2e8e4) !important;">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small fw-semibold">Spot Commission (Yr 1)</span>
                    <span class="badge pill-spot">
                        @if($isMonthlySchedule && $spotUniqueMonths > 0)
                            {{ $spotComms->count() }} records ({{ $spotUniqueMonths }} mo)
                        @else
                            {{ $spotComms->count() }} {{ \Illuminate\Support\Str::plural('record', $spotComms->count()) }}
                        @endif
                    </span>
                </div>
                <div class="fw-bold fs-6 text-dark font-monospace">₹{{ number_format($spotTotal, 2) }}</div>
            </div>
        </div>
        <div class="col-12 col-sm-3">
            <div class="p-2 px-3 border rounded-2 h-100" style="background: var(--surface-subtle, #f8faf9); border-color: var(--border-color, #e2e8e4) !important;">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small fw-semibold">
                        {{ $isMonthlySchedule ? 'Monthly Regular (Yr 2+)' : ($isYearlySchedule ? 'Yearly Regular (Yr 2+)' : 'Regular Commission') }}
                    </span>
                    <span class="badge pill-regular">
                        @if($isMonthlySchedule && $regularUniqueMonths > 0)
                            {{ $regularComms->count() }} records ({{ $regularUniqueMonths }} mo)
                        @else
                            {{ $regularComms->count() }} {{ \Illuminate\Support\Str::plural('record', $regularComms->count()) }}
                        @endif
                    </span>
                </div>
                <div class="fw-bold fs-6 text-dark font-monospace">₹{{ number_format($regularTotal, 2) }}</div>
            </div>
        </div>
        <div class="col-12 col-sm-3">
            <div class="p-2 px-3 border rounded-2 h-100" style="background: var(--surface-subtle, #f8faf9); border-color: var(--border-color, #e2e8e4) !important;">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small fw-semibold">Gap Commission</span>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;">
                        {{ $gapComms->count() }} {{ \Illuminate\Support\Str::plural('record', $gapComms->count()) }}
                    </span>
                </div>
                <div class="fw-bold fs-6 text-warning-emphasis font-monospace">₹{{ number_format($gapTotal, 2) }}</div>
            </div>
        </div>
        <div class="col-12 col-sm-3">
            <div class="p-2 px-3 bg-dark text-white border rounded-2 h-100">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small opacity-75 fw-semibold">Total Active Commission</span>
                    <span class="badge bg-white text-dark" style="font-size: 0.68rem;">{{ $isMonthlySchedule ? 'Monthly' : ($isYearlySchedule ? 'Yearly' : 'One-Time') }}</span>
                </div>
                <div class="fw-bold fs-6 font-monospace">₹{{ number_format($grandTotal, 2) }}</div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <span class="small fw-semibold text-dark">
            <i class="bi bi-calendar3-week me-1 text-primary"></i>{{ $scheduleModeLabel }}
        </span>
        <span class="text-muted small">{{ $sortedComms->count() }} total {{ \Illuminate\Support\Str::plural('entry', $sortedComms->count()) }}</span>
    </div>

    @foreach($groupedByYear as $yearNum => $yearEntries)
        @php
            $yearActive = $yearEntries->reject(fn ($c) => $c->status === Commission::STATUS_REJECTED);
            $yearTotal = (float) $yearActive->sum('calculated_amount');
            $yearHasSpot = $yearEntries->contains(fn ($c) => $c->isSpot());
            $yearHasRegular = $yearEntries->contains(fn ($c) => ! $c->isSpot());
        @endphp
        <div class="border rounded-2 mb-3 overflow-hidden shadow-none" style="background: var(--card-bg, #ffffff); border-color: var(--border-color, #e2e8e4) !important;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-bottom" style="background: var(--surface-subtle, #f8faf9); border-color: var(--border-color, #e2e8e4) !important;">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="badge bg-primary text-white">Year {{ $yearNum }}</span>
                    @if($yearHasSpot && ! $yearHasRegular)
                        <span class="badge pill-spot"><i class="bi bi-lightning-charge-fill me-1"></i>Spot Commission</span>
                    @elseif($yearHasRegular && ! $yearHasSpot)
                        <span class="badge pill-regular"><i class="bi bi-arrow-repeat me-1"></i>Regular {{ $isMonthlySchedule ? 'Monthly' : ($isYearlySchedule ? 'Yearly' : '') }} Commission</span>
                    @else
                        <span class="badge bg-secondary text-white">Spot &amp; Regular</span>
                    @endif
                    <span class="text-muted small">({{ $yearEntries->count() }} {{ \Illuminate\Support\Str::plural('record', $yearEntries->count()) }})</span>
                </div>
                <div class="fw-bold text-dark small">
                    Year {{ $yearNum }} Total: <span class="text-success font-monospace">₹{{ number_format($yearTotal, 2) }}</span>
                </div>
            </div>
            <div class="table-responsive border-0 rounded-0">
                <table class="table table-sm table-hover align-middle mb-0" style="{{ $compact ? 'font-size: 0.82rem;' : '' }}">
                    <thead class="table-light text-muted" style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.4px;">
                        <tr>
                            <th class="text-nowrap" style="min-width: 140px;">{{ $isMonthlySchedule ? 'Month / Period' : 'Period' }}</th>
                            <th class="text-nowrap" style="min-width: 85px;">Type</th>
                            @if($showAgentColumn)
                                <th class="text-nowrap" style="min-width: 200px;">Agent &amp; Rank</th>
                            @endif
                            <th class="text-end text-nowrap" style="min-width: 110px;">Base Amount</th>
                            <th class="text-center text-nowrap" style="min-width: 75px;">Rate</th>
                            <th class="text-end text-nowrap" style="min-width: 110px;">Commission</th>
                            <th class="text-center text-nowrap" style="min-width: 90px;">Status</th>
                            @if($showActionLink)
                                <th class="text-end text-nowrap" style="min-width: 170px;">Ledger # &amp; Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @php $prevMonth = null; @endphp
                        @foreach($yearEntries as $entry)
                            @php
                                $sched = CommissionService::describeScheduleEntry($entry, $resolvedDeposit);
                                $entryRate = (float) ($entry->commission_rate ?? $entry->rate ?? 0);
                                $currentMonthKey = $sched['month_number'] !== null ? $sched['month_number'] : ($sched['period_label'] ?? $entry->period);
                                $isMonthBoundary = ($prevMonth !== null && $prevMonth !== $currentMonthKey);
                                $prevMonth = $currentMonthKey;
                            @endphp
                            <tr class="{{ $entry->isRejected() ? 'opacity-50' : '' }}"
                                style="{{ $isMonthBoundary ? 'border-top: 1px solid var(--border-color, #e2e8e4);' : '' }}">
                                <td class="text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-2 text-nowrap">
                                        @if($sched['month_number'] !== null)
                                            <span class="badge {{ $entry->is_override ? 'bg-secondary bg-opacity-75' : 'bg-dark' }} text-white px-2 py-1 font-monospace text-uppercase" style="font-size: 0.68rem; letter-spacing: 0.5px;">Month {{ $sched['month_number'] }}</span>
                                            <span class="text-dark fw-semibold small text-nowrap">{{ $sched['period_label'] }}</span>
                                        @else
                                            <span class="fw-semibold text-dark small text-nowrap">{{ $sched['short_label'] }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-nowrap">
                                    @if($entry->isSpot())
                                        <span class="badge pill-spot" style="font-size: 0.68rem; padding: 3px 8px; font-weight: 600; letter-spacing: 0.5px;">SPOT</span>
                                    @else
                                        <span class="badge pill-regular" style="font-size: 0.68rem; padding: 3px 8px; font-weight: 600; letter-spacing: 0.5px;">REGULAR</span>
                                    @endif
                                </td>
                                @if($showAgentColumn)
                                    @php
                                        $entryHasCombined = $entry->hasCombinedSuperAdminOwnRank();
                                        $entryGapSummary = $entryHasCombined ? $entry->getGapComponentSummary() : null;
                                        $entryIsSelfOverride = $entry->isSelfOverride();
                                        $entryDirectSummary = ($entry->isDirect() || $entryIsSelfOverride) ? $entry->getRankComponentSummary() : ['has_dual_components' => false, 'components' => []];
                                    @endphp
                                    <td>
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <span class="fw-semibold text-dark small">{{ $entry->agent?->name ?? 'N/A' }}</span>
                                            @if($entryHasCombined)
                                                <span class="badge pill-dd" style="font-size: 0.65rem; padding: 2px 6px;" title="{{ $entry->allocation_reason }}">SUPER ADMIN + GAP</span>
                                            @elseif($entry->isGap())
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem; padding: 2px 6px;" title="{{ $entry->allocation_reason }}">GAP</span>
                                            @elseif($entry->is_override)
                                                <span class="badge pill-override" style="font-size: 0.65rem; padding: 2px 6px;">OVERRIDE</span>
                                            @else
                                                <span class="badge pill-direct" style="font-size: 0.65rem; padding: 2px 6px;">DIRECT</span>
                                            @endif
                                        </div>
                                        @if($entry->agent?->rank)
                                            <div class="text-muted small" style="font-size: 0.72rem; line-height: 1.2;">
                                                {{ $entry->agent->rank->name }}
                                                @if($entryHasCombined && $entryGapSummary)
                                                    &bull; <span class="text-warning-emphasis">R{{ $entryGapSummary['own_rank_level'] }} ({{ number_format($entryGapSummary['own_rate'], 2) }}%: ₹{{ number_format($entryGapSummary['own_amount'], 2) }}) + Gap {{ $entry->getMissingRanksSummary() }} ({{ number_format($entryGapSummary['gap_rate'], 2) }}%: ₹{{ number_format($entryGapSummary['gap_amount'], 2) }})</span>
                                                @elseif($entryDirectSummary['has_dual_components'])
                                                    &bull; <span class="text-success-emphasis" title="{{ $entry->allocation_reason }}">@if(count($entryDirectSummary['components']) > 2){{ $entryIsSelfOverride ? 'Override' : 'Cumulative' }} {{ $entryDirectSummary['ranks_summary'] }} ({{ number_format($entryRate, 2) }}%: ₹{{ number_format((float) $entry->calculated_amount, 2) }})@else{{ implode(' + ', array_map(fn ($c) => ($c['is_facilitator'] ? 'Facilitator ' : ($c['component_type'] === 'own_rank' ? 'Own ' : '')) . "R{$c['rank_level']} (" . number_format($c['rate'], 2) . '%: ₹' . number_format($c['allocated_amount'], 2) . ')', $entryDirectSummary['components'])) }}@endif</span>
                                                @elseif($entry->isGap())
                                                    &bull; <span class="text-warning-emphasis">Missing: {{ $entry->getMissingRanksSummary() }}</span>
                                                @endif
                                            </div>
                                        @elseif($entryHasCombined && $entryGapSummary)
                                            <div class="text-warning-emphasis small" style="font-size: 0.72rem; line-height: 1.2;">R{{ $entryGapSummary['own_rank_level'] }} ({{ number_format($entryGapSummary['own_rate'], 2) }}%) + Gap {{ $entry->getMissingRanksSummary() }} ({{ number_format($entryGapSummary['gap_rate'], 2) }}%)</div>
                                        @elseif($entry->isGap())
                                            <div class="text-warning-emphasis small" style="font-size: 0.72rem; line-height: 1.2;">Missing: {{ $entry->getMissingRanksSummary() }}</div>
                                        @endif
                                    </td>
                                @endif
                                <td class="text-end font-monospace text-nowrap">₹{{ number_format((float) $entry->base_amount, 2) }}</td>
                                <td class="text-center font-monospace text-nowrap">{{ number_format($entryRate, 2) }}%</td>
                                <td class="text-end fw-bold font-monospace text-nowrap {{ $entry->isRejected() ? 'text-decoration-line-through text-muted' : 'text-success' }}">
                                    ₹{{ number_format((float) $entry->calculated_amount, 2) }}
                                </td>
                                <td class="text-center text-nowrap">
                                    <span class="badge {{ $entry->getStatusBadgeClass() }}" style="font-size: 0.68rem; padding: 3px 8px; font-weight: 600; letter-spacing: 0.3px;">{{ $entry->status }}</span>
                                </td>
                                @if($showActionLink)
                                    <td class="text-end text-nowrap">
                                        <div class="d-inline-flex align-items-center justify-content-end gap-2">
                                            @include('partials.commission-action-buttons', ['commission' => $entry, 'hideView' => true, 'compact' => true])
                                            <a href="{{ route('admin.commissions.show', $entry) }}" class="font-monospace small fw-semibold text-decoration-none" title="View Commission Details">
                                                {{ $entry->commission_number }}
                                            </a>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
@if($showActionLink)
    @include('partials.commission-reject-modal')
@endif
@endif
