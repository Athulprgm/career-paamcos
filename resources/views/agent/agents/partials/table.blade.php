<!-- Desktop Table View (>= 768px) -->
<div class="d-none d-md-block table-responsive">
    <table class="table table-hover align-middle mb-0 text-nowrap">
        <thead>
            <tr>
                <th class="ps-3">Agent</th>
                <th>Rank</th>
                <th>Contact</th>
                <th>Branch / Area</th>
                <th class="text-center">Leads</th>
                <th class="text-center">Sub-Agents</th>
                <th>Joined</th>
                <th>Status</th>
                <th class="text-end pe-3">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($downlines as $downline)
                <tr>
                    <td class="ps-3">
                        <div class="d-flex align-items-center gap-2.5">
                            @if($downline->profile_image_url)
                                <img src="{{ $downline->profile_image_url }}" alt="{{ $downline->name }}" class="agent-table-avatar object-fit-cover">
                            @else
                                <div class="agent-table-avatar">
                                    {{ strtoupper(substr($downline->name, 0, 1)) }}
                                </div>
                            @endif
                            <div class="min-w-0">
                                <a href="{{ route('agent.agents.show', $downline) }}" class="agent-name-link text-decoration-none d-block text-truncate" style="max-width: 190px;">
                                    {{ $downline->name }}
                                </a>
                                <span class="badge bg-light text-dark font-monospace border num-tabular" style="font-size: 0.72rem;">
                                    {{ $downline->member_code ?? $downline->agent_id }}
                                </span>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border">
                            <i class="bi bi-award me-1 text-muted"></i>{{ $downline->rank?->name ?? 'Agent' }}
                        </span>
                    </td>
                    <td>
                        @if($downline->phone)
                            <div>
                                <a href="tel:{{ $downline->phone }}" class="text-decoration-none text-dark num-tabular small d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-telephone text-muted"></i>
                                    <span>{{ $downline->phone }}</span>
                                </a>
                            </div>
                        @endif
                        @if($downline->email)
                            <div class="small text-muted">
                                <a href="mailto:{{ $downline->email }}" class="text-decoration-none text-muted d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-envelope text-muted"></i>
                                    <span class="text-truncate" style="max-width: 170px;">{{ $downline->email }}</span>
                                </a>
                            </div>
                        @endif
                    </td>
                    <td>
                        <div class="small fw-semibold text-dark d-flex align-items-center gap-1">
                            <i class="bi bi-building text-muted"></i>
                            <span>{{ $downline->branch?->name ? ucwords(strtolower($downline->branch->name)) : 'Free Field' }}</span>
                        </div>
                        @if($downline->place)
                            <div class="small text-muted d-flex align-items-center gap-1" style="font-size:0.75rem;">
                                <i class="bi bi-geo-alt text-primary"></i>
                                <span>{{ $downline->place }}</span>
                            </div>
                        @endif
                    </td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border num-tabular px-2.5 py-1" title="{{ (int) ($downline->leads_count ?? 0) }} leads generated">
                            <i class="bi bi-briefcase text-primary me-1"></i>{{ number_format((int) ($downline->leads_count ?? 0)) }}
                        </span>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border num-tabular px-2.5 py-1" title="{{ (int) ($downline->downline_agents_count ?? 0) }} team members">
                            <i class="bi bi-people text-success me-1"></i>{{ number_format((int) ($downline->downline_agents_count ?? 0)) }}
                        </span>
                    </td>
                    <td>
                        <span class="small text-muted num-tabular">
                            {{ $downline->joining_date ? $downline->joining_date->format('d M Y') : '—' }}
                        </span>
                    </td>
                    <td>
                        @if(strtolower((string) $downline->status) === 'active')
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Active</span>
                            </span>
                        @elseif(strtolower((string) $downline->status) === 'pending')
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-hourglass-split"></i>
                                <span>Pending</span>
                            </span>
                        @elseif(strtolower((string) $downline->status) === 'rejected')
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-x-circle-fill"></i>
                                <span>Rejected</span>
                            </span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-slash-circle"></i>
                                <span>Inactive</span>
                            </span>
                        @endif
                    </td>
                    <td class="text-end pe-3">
                        <a href="{{ route('agent.agents.show', $downline) }}" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1 px-2.5 py-1" title="View agent details">
                            <i class="bi bi-eye"></i>
                            <span>View</span>
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center py-5">
                        <div class="text-muted p-4">
                            <div class="agent-kpi-icon-pill mx-auto mb-3" style="width: 52px; height: 52px; font-size: 1.4rem;">
                                <i class="bi bi-people"></i>
                            </div>
                            @if(request()->hasAny(['search', 'status']))
                                <h6 class="fw-bold text-dark mb-1">No matching agents found</h6>
                                <p class="small text-muted mb-3" style="max-width: 420px; margin-inline: auto;">No downline agents matched your current search filters. Try clearing your search query or switching status.</p>
                                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 px-3" onclick="if(window.resetAgentFilters) window.resetAgentFilters();">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                    <span>Clear Filters</span>
                                </button>
                            @else
                                <h6 class="fw-bold text-dark mb-1">No downline agents yet</h6>
                                <p class="small text-muted mb-3" style="max-width: 460px; margin-inline: auto;">You haven't recruited any downline team members yet. Expand your network and earn multi-tier commission rewards by sponsoring new agents.</p>
                                <a href="{{ route('agent.agents.create') }}" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1.5 px-3 py-1.5 shadow-sm">
                                    <i class="bi bi-person-plus-fill"></i>
                                    <span>Add First Agent</span>
                                </a>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<!-- Mobile App Feed Cards (< 768px) -->
<div class="d-block d-md-none p-2 p-sm-3">
    @forelse($downlines as $downline)
    <div class="mobile-feed-card">
        <!-- Top Row: Avatar + Details (Name, Code, Status) -->
        <div class="d-flex align-items-start gap-2.5 mb-2.5">
            @if($downline->profile_image_url)
                <img src="{{ $downline->profile_image_url }}" alt="{{ $downline->name }}" class="agent-table-avatar object-fit-cover">
            @else
                <div class="agent-table-avatar">
                    {{ strtoupper(substr($downline->name, 0, 1)) }}
                </div>
            @endif
            <div class="flex-grow-1 min-w-0">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                    <a href="{{ route('agent.agents.show', $downline) }}" class="agent-name-link text-decoration-none text-truncate fw-bold">
                        {{ $downline->name }}
                    </a>
                    <div class="flex-shrink-0">
                        @if(strtolower((string) $downline->status) === 'active')
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5 d-inline-flex align-items-center gap-1" style="font-size: 0.7rem;">
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Active</span>
                            </span>
                        @elseif(strtolower((string) $downline->status) === 'pending')
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-0.5 d-inline-flex align-items-center gap-1" style="font-size: 0.7rem;">
                                <i class="bi bi-hourglass-split"></i>
                                <span>Pending</span>
                            </span>
                        @elseif(strtolower((string) $downline->status) === 'rejected')
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-0.5 d-inline-flex align-items-center gap-1" style="font-size: 0.7rem;">
                                <i class="bi bi-x-circle-fill"></i>
                                <span>Rejected</span>
                            </span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-0.5 d-inline-flex align-items-center gap-1" style="font-size: 0.7rem;">
                                <i class="bi bi-slash-circle"></i>
                                <span>Inactive</span>
                            </span>
                        @endif
                    </div>
                </div>
                <span class="badge bg-light text-dark font-monospace border num-tabular" style="font-size: 0.7rem;">
                    {{ $downline->member_code ?? $downline->agent_id }}
                </span>
            </div>
        </div>

        <!-- Meta Pills Row -->
        <div class="d-flex flex-wrap gap-1.5 mb-2.5 pt-1">
            <span class="badge bg-light text-dark border">
                <i class="bi bi-award text-muted me-1"></i>{{ $downline->rank?->name ?? 'Agent' }}
            </span>
            <span class="badge bg-light text-dark border">
                <i class="bi bi-building text-muted me-1"></i>{{ $downline->branch?->name ? ucwords(strtolower($downline->branch->name)) : 'Free Field' }}
            </span>
            <span class="badge bg-light text-dark border num-tabular">
                <i class="bi bi-briefcase text-primary me-1"></i>{{ number_format((int) ($downline->leads_count ?? 0)) }} Leads
            </span>
            <span class="badge bg-light text-dark border num-tabular">
                <i class="bi bi-people text-success me-1"></i>{{ number_format((int) ($downline->downline_agents_count ?? 0)) }} Downlines
            </span>
        </div>

        <!-- Quick 1-Tap Mobile Actions Strip -->
        <div class="d-flex align-items-center justify-content-between gap-1 pt-2 border-top">
            <div class="d-flex align-items-center gap-1.5">
                @if($downline->phone)
                <a href="tel:{{ $downline->phone }}" class="btn btn-sm btn-outline-dark d-inline-flex align-items-center gap-1 px-2.5 py-1" style="font-size: 0.78rem;">
                    <i class="bi bi-telephone-fill text-success"></i>
                    <span>Call</span>
                </a>
                @php
                    $cleanPhone = preg_replace('/[^0-9]/', '', (string) $downline->phone);
                @endphp
                @if($cleanPhone)
                <a href="https://wa.me/{{ $cleanPhone }}?text={{ urlencode('Hello ' . $downline->name . ', greetings from MultiCred.') }}" target="_blank" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1 px-2.5 py-1" style="font-size: 0.78rem;" title="Chat on WhatsApp">
                    <i class="bi bi-whatsapp"></i>
                    <span>Chat</span>
                </a>
                @endif
                @endif

                @if($downline->email)
                <a href="mailto:{{ $downline->email }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 px-2 py-1" style="font-size: 0.78rem;" title="Send Email">
                    <i class="bi bi-envelope"></i>
                </a>
                @endif
            </div>

            <div>
                <a href="{{ route('agent.agents.show', $downline) }}" class="btn btn-sm btn-primary px-3 py-1 d-inline-flex align-items-center gap-1 shadow-sm" style="font-size: 0.78rem;">
                    <span>Profile</span>
                    <i class="bi bi-chevron-right"></i>
                </a>
            </div>
        </div>
    </div>
    @empty
    <div class="text-center py-5 text-muted p-3">
        <div class="agent-kpi-icon-pill mx-auto mb-3" style="width: 48px; height: 48px; font-size: 1.3rem;">
            <i class="bi bi-people"></i>
        </div>
        @if(request()->hasAny(['search', 'status']))
            <h6 class="fw-bold text-dark mb-1">No matching agents found</h6>
            <p class="small text-muted mb-3">Try adjusting your search criteria or clearing filters.</p>
            <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 px-3" onclick="if(window.resetAgentFilters) window.resetAgentFilters();">
                <i class="bi bi-arrow-counterclockwise"></i>
                <span>Clear Filters</span>
            </button>
        @else
            <h6 class="fw-bold text-dark mb-1">No downline agents yet</h6>
            <p class="small text-muted mb-3">You haven't recruited any downline team members yet. Expand your network by adding new agents under your sponsorship.</p>
            <a href="{{ route('agent.agents.create') }}" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1.5 px-3 py-1.5 shadow-sm">
                <i class="bi bi-person-plus-fill"></i>
                <span>Add First Agent</span>
            </a>
        @endif
    </div>
    @endforelse
</div>

@if($downlines->hasPages())
    <div class="card-footer bg-white border-top p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="text-muted small num-tabular">
            Showing {{ $downlines->firstItem() ?? 0 }} to {{ $downlines->lastItem() ?? 0 }} of {{ number_format($downlines->total()) }} agents
        </span>
        <div>
            {{ $downlines->links() }}
        </div>
    </div>
@endif