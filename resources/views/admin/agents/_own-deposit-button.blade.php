@if($ownDepositAgent->status === 'active'
    && ! $ownDepositAgent->self_deposits_count
    && (auth()->user()->isSuperAdmin() || auth()->user()->isBranchAdmin() || auth()->user()->hasPermission('create-deposits')))
    <a href="{{ route('admin.deposits.create', ['agent_id' => $ownDepositAgent->id, 'self' => 1]) }}"
       class="btn btn-sm btn-outline-warning text-dark px-2 py-1" title="This agent has no deposit in their own name">
        <i class="bi bi-plus-lg me-1"></i>Add Deposit
    </a>
@endif
