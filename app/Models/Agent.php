<?php

namespace App\Models;

use App\Services\NumberingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class Agent extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'agents';

    protected static function booted(): void
    {
        static::creating(function (Agent $agent) {
            if (empty($agent->agent_id) && empty($agent->member_code)) {
                $code = static::generateAgentId($agent->name, $agent->joining_date, $agent->isSuperAdmin());
                $agent->agent_id = $code;
                $agent->member_code = $code;
            } elseif (empty($agent->agent_id)) {
                $agent->agent_id = $agent->member_code;
            } elseif (empty($agent->member_code)) {
                $agent->member_code = $agent->agent_id;
            }

            static::releaseTrashedUniqueConflicts(
                $agent->agent_id ?? $agent->member_code,
                $agent->email
            );
        });

        static::created(function (Agent $agent) {
            if (! empty($agent->agent_id)) {
                app(NumberingService::class)->recordUsage('agent', (string) $agent->agent_id);
            }
        });

        static::saving(function (Agent $agent) {
            if ($agent->isDirty('email')) {
                User::guardReservedEmail($agent->email);
            }
            if ($agent->exists && $agent->isDirty('parent_agent_id') && $agent->parent_agent_id !== null) {
                $parentId = (int) $agent->parent_agent_id;
                if ($parentId === (int) $agent->id) {
                    throw ValidationException::withMessages([
                        'parent_agent_id' => 'An agent cannot be their own parent upline agent.',
                    ]);
                }

                if (static::wouldCreateHierarchyCycle($agent, $parentId)) {
                    throw ValidationException::withMessages([
                        'parent_agent_id' => 'Circular hierarchy detected: assigning this parent agent would create an upline loop.',
                    ]);
                }
            }
        });

        static::deleted(function (Agent $agent) {
            if (! $agent->isForceDeleting()) {
                $agent->releaseUniqueIdentifiers();
            }
        });
    }

    public static function generateAgentId(?string $name = null, $joiningDate = null, bool $isSuperAdmin = false): string
    {
        return app(NumberingService::class)->generateAgentId($name, $joiningDate, $isSuperAdmin);
    }

    /**
     * Build a unique placeholder member code for a soft-deleted agent record.
     */
    public static function buildDeletedMemberCode(int $id): string
    {
        return 'DEL#'.$id;
    }

    /**
     * Build a unique archived email address for a soft-deleted agent record.
     */
    public static function buildDeletedEmail(int $id, ?string $email): string
    {
        $prefix = 'deleted_'.$id.'_';
        $emailValue = (string) $email;

        if (str_starts_with($emailValue, $prefix)) {
            return substr($emailValue, 0, 255);
        }

        return substr($prefix.$emailValue, 0, 255);
    }

    /**
     * Release unique identifier columns on a soft-deleted agent so deleted codes can be reused.
     */
    public function releaseUniqueIdentifiers(): void
    {
        DB::table($this->getTable())
            ->where('id', $this->id)
            ->whereNotNull('deleted_at')
            ->update([
                'agent_id' => null,
                'member_code' => static::buildDeletedMemberCode((int) $this->id),
                'email' => static::buildDeletedEmail((int) $this->id, $this->email),
            ]);
    }

    /**
     * Release unique identifiers on any soft-deleted agents colliding with a code or email.
     */
    public static function releaseTrashedUniqueConflicts(?string $agentCode = null, ?string $email = null, ?int $ignoreId = null): void
    {
        $cleanCode = $agentCode !== null ? trim($agentCode) : '';
        $cleanEmail = $email !== null ? trim($email) : '';

        if ($cleanCode === '' && $cleanEmail === '') {
            return;
        }

        $query = static::onlyTrashed();

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        $query->where(function ($sub) use ($cleanCode, $cleanEmail) {
            if ($cleanCode !== '') {
                $sub->where('agent_id', $cleanCode)
                    ->orWhere('member_code', $cleanCode);
            }

            if ($cleanEmail !== '') {
                if ($cleanCode !== '') {
                    $sub->orWhere('email', $cleanEmail);
                } else {
                    $sub->where('email', $cleanEmail);
                }
            }
        });

        $query->get()->each(function (Agent $trashedAgent): void {
            $trashedAgent->releaseUniqueIdentifiers();
        });
    }

    /**
     * Build unique validation rules for agent_id and member_code excluding soft-deleted agents.
     *
     * @return array<int, Unique>
     */
    public static function uniqueCodeValidationRules(?int $ignoreId = null): array
    {
        $agentIdRule = Rule::unique('agents', 'agent_id')->whereNull('deleted_at');
        $memberCodeRule = Rule::unique('agents', 'member_code')->whereNull('deleted_at');

        if ($ignoreId !== null) {
            $agentIdRule->ignore($ignoreId);
            $memberCodeRule->ignore($ignoreId);
        }

        return [$agentIdRule, $memberCodeRule];
    }

    /**
     * Build a unique validation rule for email excluding soft-deleted agents.
     */
    public static function uniqueEmailValidationRule(?int $ignoreId = null): Unique
    {
        $rule = Rule::unique('agents', 'email')->whereNull('deleted_at');

        if ($ignoreId !== null) {
            $rule->ignore($ignoreId);
        }

        return $rule;
    }

    /**
     * Check whether assigning $parentAgentId as parent of $agent would create a self-reference or upline cycle.
     */
    public static function wouldCreateHierarchyCycle(Agent $agent, ?int $parentAgentId): bool
    {
        if (! $agent->exists || $parentAgentId === null) {
            return false;
        }

        if ((int) $agent->id === $parentAgentId) {
            return true;
        }

        $visited = [(int) $agent->id => true];
        $cursorId = $parentAgentId;
        $depth = 0;

        while ($cursorId !== null && $depth < 100) {
            if (isset($visited[$cursorId])) {
                return true;
            }

            $visited[$cursorId] = true;
            $nextParentId = static::withTrashed()->where('id', $cursorId)->value('parent_agent_id');
            $cursorId = $nextParentId !== null ? (int) $nextParentId : null;
            $depth++;
        }

        return false;
    }

    public const MAGIC_LOGIN_EXPIRY_MINUTES = 60;

    protected bool $viewablePasswordResolved = false;

    protected ?string $resolvedEncryptedCipher = null;

    protected ?string $resolvedViewablePassword = null;

    /**
     * Build the keyed HMAC-SHA256 verification digest for a magic login link.
     */
    public function magicLoginHash(string $nonce = ''): string
    {
        $passwordFingerprint = hash('sha256', (string) ($this->getAttributes()['password'] ?? ''));
        $payload = implode('|', [
            (string) $this->id,
            strtolower((string) $this->email),
            (string) $this->created_at?->getTimestamp(),
            $nonce,
            $passwordFingerprint,
        ]);

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    /**
     * Generate a short-lived, single-use, cryptographically signed direct login link for this agent.
     */
    public function generateLoginLink(int $expirationMinutes = self::MAGIC_LOGIN_EXPIRY_MINUTES): string
    {
        $nonce = Str::random(32);

        return URL::temporarySignedRoute(
            'agent.magic-login',
            now()->addMinutes($expirationMinutes),
            [
                'agent' => $this->id,
                'nonce' => $nonce,
                'hash' => $this->magicLoginHash($nonce),
            ]
        );
    }

    protected $fillable = [
        'user_id',
        'member_code',
        'agent_id',
        'name',
        'email',
        'password',
        'phone',
        'address',
        'place',
        'branch_id',
        'rank_id',
        'reporting_staff_id',
        'position_id',
        'parent_agent_id',
        'joining_date',
        'status',
        'profile_image',
    ];

    protected $hidden = [
        'password',
        'encrypted_password',
    ];

    protected $casts = [
        'joining_date' => 'date',
        'password' => 'hashed',
        'encrypted_password' => 'encrypted',
    ];

    // ─── Accessors & Mutators ─────────────────────────────────────────────────

    public function getProfileImageUrlAttribute(): ?string
    {
        $image = $this->profile_image;

        if (empty($image) && $this->user_id) {
            $user = $this->relationLoaded('user') ? $this->user : $this->user;
            if ($user && $user->profile_image_url) {
                return $user->profile_image_url;
            }
        }

        if (! empty($image)) {
            if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
                return $image;
            }

            if (file_exists(public_path($image))) {
                return asset($image);
            }

            $relativePath = ltrim((string) preg_replace('#^/?storage/#', '', $image), '/');

            return asset('storage/'.$relativePath);
        }

        if ($this->isSuperAdmin()) {
            if (file_exists(public_path('logo.png'))) {
                return asset('logo.png');
            }

            if (file_exists(public_path('logo-transparent.png'))) {
                return asset('logo-transparent.png');
            }
        }

        return null;
    }

    public function getIdCoverUrlAttribute(): ?string
    {
        if (file_exists(public_path('images/agent-id-cover.jpg'))) {
            return asset('images/agent-id-cover.jpg');
        }

        if (file_exists(public_path('agent-id-cover.jpg'))) {
            return asset('agent-id-cover.jpg');
        }

        return null;
    }

    public function isSuperAdmin(): bool
    {
        if ($this->relationLoaded('user') && $this->user) {
            return $this->user->isSuperAdmin();
        }

        if ($this->user_id) {
            return (bool) $this->user?->isSuperAdmin();
        }

        return strtolower((string) ($this->email ?? '')) === 'superadmin@multicred.com'
            || strtolower((string) ($this->name ?? '')) === 'super administrator';
    }

    /**
     * Check if this agent holds the top career rank (Deputy Director, Level 12) or is Super Admin.
     */
    public function isDeputyDirector(): bool
    {
        return (int) ($this->rank?->level ?? $this->careerLevel?->level ?? 0) === 12
            || in_array(strtoupper((string) ($this->rank?->code ?? $this->careerLevel?->code ?? '')), ['DEPUTY_DIRECTOR', 'DEPUTY DIRECTOR'], true)
            || $this->isSuperAdmin();
    }

    /**
     * Retrieve the society's apex Deputy Director (Rank 12) agent profile.
     */
    public static function getDeputyDirectorAgent(): ?Agent
    {
        // 1. Try to get through Super Admin user profile
        $superAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))
            ->first()
            ?? User::where('email', 'superadmin@multicred.com')->first();

        if ($superAdmin) {
            $agent = $superAdmin->ensureSuperAdminAgentProfile();
            if ($agent) {
                return $agent;
            }
        }

        // 2. Query active agent with Rank Level 12 (Deputy Director)
        return static::whereHas('rank', function ($q) {
            $q->where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR');
        })->where('status', self::STATUS_ACTIVE)->first()
            ?? static::whereHas('rank', function ($q) {
                $q->where('level', 12)->orWhere('code', 'DEPUTY_DIRECTOR');
            })->first();
    }

    public function getAgentIdAttribute(): ?string
    {
        return $this->attributes['agent_id'] ?? $this->attributes['member_code'] ?? null;
    }

    public function getAgentCodeAttribute(): ?string
    {
        return $this->attributes['agent_id'] ?? $this->attributes['member_code'] ?? null;
    }

    public function setAgentIdAttribute($value): void
    {
        $this->attributes['agent_id'] = $value;
        if (empty($this->attributes['member_code'])) {
            $this->attributes['member_code'] = $value;
        }
    }

    public function setMemberCodeAttribute($value): void
    {
        $this->attributes['member_code'] = $value;
        if (empty($this->attributes['agent_id'])) {
            $this->attributes['agent_id'] = $value;
        }
    }

    // ─── Relationships ───────────────────────────────────────────────────────

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function rank()
    {
        return $this->belongsTo(AgentRank::class, 'rank_id');
    }

    public function reportingStaff()
    {
        return $this->belongsTo(Staff::class, 'reporting_staff_id');
    }

    public function parentAgent()
    {
        return $this->belongsTo(Agent::class, 'parent_agent_id');
    }

    public function downlineAgents()
    {
        return $this->hasMany(Agent::class, 'parent_agent_id');
    }

    public function customers()
    {
        return $this->hasMany(Customer::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * Deposits this agent holds in their own name.
     */
    public function selfDeposits(): HasMany
    {
        return $this->hasMany(Deposit::class, 'self_agent_id');
    }

    public function deposits()
    {
        return $this->hasMany(Deposit::class);
    }

    public function collections()
    {
        return $this->hasMany(DepositCollection::class);
    }

    public function commissions()
    {
        return $this->hasMany(Commission::class);
    }

    public function careerLevel()
    {
        return $this->belongsTo(CareerLevel::class, 'rank_id');
    }

    public function promotionRequests()
    {
        return $this->hasMany(PromotionRequest::class, 'agent_id');
    }

    public function profileChangeRequests()
    {
        return $this->hasMany(AgentProfileChangeRequest::class, 'agent_id');
    }

    public function careerHistories()
    {
        return $this->hasMany(CareerHistory::class, 'agent_id')->latest('promotion_date');
    }

    public function activePromotionRequest()
    {
        return $this->hasOne(PromotionRequest::class, 'agent_id')->where('status', PromotionRequest::STATUS_PENDING_REVIEW);
    }

    public function targetAssignments()
    {
        return $this->hasMany(AgentTargetAssignment::class, 'agent_id')->latest('effective_from');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function agentNotifications()
    {
        return $this->hasMany(AgentNotification::class, 'agent_id');
    }

    public function deviceTokens()
    {
        return $this->hasMany(AgentDeviceToken::class, 'agent_id');
    }

    public function shareAccount()
    {
        return $this->hasOne(ShareAccount::class, 'agent_id');
    }

    public function shareTransactions()
    {
        return $this->hasMany(ShareTransaction::class, 'agent_id')->latest('id');
    }

    public function pigmiSetting()
    {
        return $this->hasOne(PigmiAgentSetting::class, 'agent_id');
    }

    public function pigmiCustomerAccounts()
    {
        return $this->hasMany(PigmiCustomerAccount::class, 'assigned_agent_id');
    }

    public function pigmiCollections()
    {
        return $this->hasMany(PigmiCollection::class, 'agent_id')->latest('id');
    }

    public function isPigmiEnabled(): bool
    {
        $setting = $this->relationLoaded('pigmiSetting')
            ? $this->getRelation('pigmiSetting')
            : $this->pigmiSetting()->first();

        return (bool) ($setting?->is_pigmi_enabled ?? false);
    }

    public function isPigmiOnly(): bool
    {
        $setting = $this->relationLoaded('pigmiSetting')
            ? $this->getRelation('pigmiSetting')
            : $this->pigmiSetting()->first();

        return (bool) ($setting?->is_pigmi_only ?? false);
    }

    public function schemePermissions()
    {
        return $this->hasMany(PigmiAgentSchemePermission::class, 'agent_id');
    }

    public function collectionAssignments()
    {
        return $this->hasMany(CollectionCustomerAssignment::class, 'agent_id');
    }

    public function depositCollectionSubmissions()
    {
        return $this->hasMany(DepositCollectionSubmission::class, 'agent_id');
    }

    public function cashSettlements()
    {
        return $this->hasMany(AgentCashSettlement::class, 'agent_id');
    }

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_PENDING = 'pending';

    public const STATUS_REJECTED = 'rejected';

    // ─── Scopes ──────────────────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->where('status', self::STATUS_ACTIVE)
                ->orWhere('status', 'ACTIVE');
        });
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeSearch($query, $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('agent_id', 'like', "%{$term}%")
                ->orWhere('member_code', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%");
        });
    }

    public function scopeByBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * Scope to normal agents (excludes dedicated Pigmi-only collection agents).
     */
    public function scopeNormalAgents($query)
    {
        return $query->whereDoesntHave('pigmiSetting', function ($q): void {
            $q->where('is_pigmi_only', true);
        });
    }

    /**
     * Scope to dedicated Pigmi-only collection agents.
     */
    public function scopeCollectionAgents($query)
    {
        return $query->whereHas('pigmiSetting', function ($q): void {
            $q->where('is_pigmi_only', true);
        });
    }

    /**
     * Scope to all agents configured for Pigmi collection (dedicated or dual-role).
     */
    public function scopePigmiConfigured($query)
    {
        return $query->whereHas('pigmiSetting');
    }

    /**
     * Exclude the Super Admin's apex Deputy Director profile from general agent credential listings.
     */
    public function scopeExcludeSuperAdmin($query)
    {
        return $query->where(function ($q): void {
            $q->whereNull('email')
                ->orWhereRaw('LOWER(email) != ?', ['superadmin@multicred.com']);
        })->where(function ($q): void {
            $q->whereNull('name')
                ->orWhereRaw('LOWER(name) != ?', ['super administrator']);
        })->whereDoesntHave('user.roles', function ($q): void {
            $q->where('slug', 'super_admin');
        });
    }

    /**
     * Persist an AES-encrypted recoverable copy of the agent's password
     * for Super Admin viewing/recovery without storing Super Admin's own password.
     */
    public function saveViewablePassword(?string $plainPassword): void
    {
        if ($plainPassword === null || $plainPassword === '' || $this->isSuperAdmin()) {
            return;
        }

        if ($this->getViewablePassword() === $plainPassword) {
            return;
        }

        $this->encrypted_password = $plainPassword;
        $this->saveQuietly();
        $this->resolvedEncryptedCipher = $this->getAttributes()['encrypted_password'] ?? null;
        $this->resolvedViewablePassword = $plainPassword;
        $this->viewablePasswordResolved = true;
    }

    /**
     * Decrypt and return the stored agent password if available (cached by raw ciphertext).
     */
    public function getViewablePassword(): ?string
    {
        $rawEncrypted = $this->getAttributes()['encrypted_password'] ?? null;

        if ($this->viewablePasswordResolved && $this->resolvedEncryptedCipher === $rawEncrypted) {
            return $this->resolvedViewablePassword;
        }

        if ($rawEncrypted === null || $rawEncrypted === '' || $this->isSuperAdmin()) {
            $this->resolvedEncryptedCipher = $rawEncrypted;
            $this->resolvedViewablePassword = null;
            $this->viewablePasswordResolved = true;

            return null;
        }

        try {
            $decrypted = $this->encrypted_password;
            $this->resolvedViewablePassword = is_string($decrypted) && $decrypted !== '' ? $decrypted : null;
        } catch (\Throwable) {
            $this->resolvedViewablePassword = null;
        }

        $this->resolvedEncryptedCipher = $rawEncrypted;
        $this->viewablePasswordResolved = true;

        return $this->resolvedViewablePassword;
    }

    /**
     * Determine whether an encrypted recoverable password is available for this agent.
     */
    public function hasViewablePassword(): bool
    {
        return $this->getViewablePassword() !== null;
    }

    public function isActive(): bool
    {
        return strtolower((string) $this->status) === self::STATUS_ACTIVE;
    }

    public function isPending(): bool
    {
        return strtolower((string) $this->status) === self::STATUS_PENDING;
    }

    public function isRejected(): bool
    {
        return strtolower((string) $this->status) === self::STATUS_REJECTED;
    }

    public function getStatusBadgeClass(): string
    {
        return match (strtolower((string) $this->status)) {
            self::STATUS_ACTIVE => 'badge-active',
            self::STATUS_PENDING => 'badge-pending',
            self::STATUS_REJECTED => 'badge-inactive',
            default => 'badge-inactive',
        };
    }
}
