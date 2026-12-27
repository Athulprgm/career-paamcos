<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MailDeliveryLog extends Model
{
    protected $table = 'mail_delivery_logs';

    public const STATUS_SENT = 'SENT';

    public const STATUS_FAILED = 'FAILED';

    public const TRIGGER_AUTO = 'AUTO';

    public const TRIGGER_MANUAL = 'MANUAL';

    public const TYPE_DEPOSIT_DETAILS = 'deposit_details';

    public const TYPE_DEPOSIT_LIFECYCLE = 'deposit_lifecycle';

    public const TYPE_DEPOSIT_PAYMENT_DUE = 'deposit_payment_due';

    public const TYPE_DEPOSIT_MATURITY_REMINDER = 'deposit_maturity_reminder';

    public const TYPE_DEPOSIT_COLLECTION_RECEIPT = 'deposit_collection_receipt';

    public const TYPE_PIGMI_COLLECTION_INVOICE = 'pigmi_collection_invoice';

    public const TYPE_AGENT_DUE_DIGEST = 'agent_due_digest';

    public const TYPE_COMMISSION_STATUS = 'commission_status';

    public const TYPE_TEST_EMAIL = 'test_email';

    protected $fillable = [
        'mail_type',
        'trigger_type',
        'recipient_email',
        'recipient_name',
        'recipient_type',
        'cc_emails',
        'subject',
        'mailable_class',
        'related_type',
        'related_id',
        'dedupe_key',
        'status',
        'error_message',
        'sent_by',
        'sent_at',
        'meta',
    ];

    protected $casts = [
        'cc_emails' => 'array',
        'meta' => 'array',
        'sent_at' => 'datetime',
    ];

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    public function isSent(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_SENT;
    }

    public function isFailed(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_FAILED;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::typeLabels()[$this->mail_type] ?? ucwords(str_replace('_', ' ', (string) $this->mail_type));
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_DEPOSIT_DETAILS => 'Deposit Details',
            self::TYPE_DEPOSIT_LIFECYCLE => 'Deposit Lifecycle',
            self::TYPE_DEPOSIT_PAYMENT_DUE => 'Payment Due Reminder',
            self::TYPE_DEPOSIT_MATURITY_REMINDER => 'Maturity Reminder',
            self::TYPE_DEPOSIT_COLLECTION_RECEIPT => 'Deposit Collection Receipt',
            self::TYPE_PIGMI_COLLECTION_INVOICE => 'Pigmi Collection Invoice',
            self::TYPE_AGENT_DUE_DIGEST => 'Agent Due Digest',
            self::TYPE_COMMISSION_STATUS => 'Commission Update',
            self::TYPE_TEST_EMAIL => 'Test Email',
        ];
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.trim($term).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->where('recipient_email', 'like', $like)
                ->orWhere('recipient_name', 'like', $like)
                ->orWhere('subject', 'like', $like)
                ->orWhere('error_message', 'like', $like);
        });
    }
}
