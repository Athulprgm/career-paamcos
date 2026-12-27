<ul class="nav nav-tabs mb-3 flex-nowrap mc-tabs-scroll pb-0">
    <li class="nav-item">
        <a class="nav-link text-nowrap {{ request()->routeIs('superadmin.promotion-management.index', 'superadmin.promotion-management.agents.show') ? 'active fw-semibold' : '' }}"
           href="{{ route('superadmin.promotion-management.index') }}">
            <i class="bi bi-speedometer2 me-1"></i>Monitoring &amp; Eligible
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-nowrap {{ request()->routeIs('superadmin.promotion-management.weightages*') ? 'active fw-semibold' : '' }}"
           href="{{ route('superadmin.promotion-management.weightages') }}">
            <i class="bi bi-percent me-1"></i>Scheme Weightages &amp; DD Overrides
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-nowrap {{ request()->routeIs('superadmin.promotion-management.targets*') ? 'active fw-semibold' : '' }}"
           href="{{ route('superadmin.promotion-management.targets') }}">
            <i class="bi bi-sliders me-1"></i>Rank Targets &amp; Policy
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-nowrap {{ request()->routeIs('superadmin.promotion-management.reversals*') ? 'active fw-semibold' : '' }}"
           href="{{ route('superadmin.promotion-management.reversals') }}">
            <i class="bi bi-arrow-counterclockwise me-1"></i>Reversal Reviews
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link text-nowrap {{ request()->routeIs('superadmin.promotion-management.history') ? 'active fw-semibold' : '' }}"
           href="{{ route('superadmin.promotion-management.history') }}">
            <i class="bi bi-clock-history me-1"></i>History &amp; Audit Logs
        </a>
    </li>
</ul>
