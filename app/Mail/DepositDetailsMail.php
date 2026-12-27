<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Deposit;
use App\Models\DepositCollection;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DepositDetailsMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public string $societyName;

    public string $headline;

    public string $eyebrow;

    public string $introText;

    public ?DepositCollection $nextDueInstallment = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $kspDetails = null;

    public function __construct(
        public Deposit $deposit,
        public string $eventType = 'details',
        public ?string $customMessage = null,
    ) {
        $this->deposit->loadMissing([
            'customer',
            'lead',
            'branch',
            'agent.rank',
            'scheme.schemeType',
            'collections',
        ]);

        $this->societyName = $this->resolveSocietyName();
        $this->kspDetails = $this->deposit->isKsp() ? $this->deposit->getKspDetails() : null;

        $this->nextDueInstallment = $this->deposit->collections
            ->whereNotIn('status', [DepositCollection::STATUS_PAID, DepositCollection::STATUS_CANCELLED])
            ->sortBy('due_date')
            ->first();

        [$this->eyebrow, $this->headline, $this->introText] = match ($this->eventType) {
            'created' => [
                'DEPOSIT REGISTRATION • CONFIRMATION',
                'Deposit Account Registered',
                'Your deposit account application has been registered with our society. Please review your deposit summary below.',
            ],
            'approved' => [
                'DEPOSIT UPDATE • APPROVED',
                'Deposit Account Approved',
                'Your deposit account has been verified and approved. Please review the confirmed account terms below.',
            ],
            'activated' => [
                'DEPOSIT ACTIVE • WELCOME SUMMARY',
                'Deposit Account Activated',
                'Your deposit account is now active and earning returns as per the contracted scheme terms.',
            ],
            'matured' => [
                'MATURITY NOTICE • ACCOUNT MATURED',
                'Your Deposit Has Matured',
                'Your deposit account has reached maturity. Please contact your branch or servicing advisor to process settlement or renewal.',
            ],
            'closed' => [
                'SETTLEMENT NOTICE • ACCOUNT CLOSED',
                'Deposit Account Closed',
                'Your deposit account has been closed. Please retain this summary for your financial records.',
            ],
            'rejected' => [
                'APPLICATION UPDATE • NOT APPROVED',
                'Deposit Application Rejected',
                'We regret to inform you that your deposit application could not be approved at this time. Please see the remarks below.',
            ],
            default => [
                'OFFICIAL DEPOSIT STATEMENT • ACCOUNT SUMMARY',
                'Deposit Account Details',
                'Here is the complete summary of your deposit account for your reference.',
            ],
        };
    }

    public function envelope(): Envelope
    {
        $number = (string) $this->deposit->deposit_number;

        $subjectSuffix = match ($this->eventType) {
            'created' => "Deposit Registered ({$number})",
            'approved' => "Deposit Approved ({$number})",
            'activated' => "Deposit Activated ({$number})",
            'matured' => "Deposit Matured ({$number})",
            'closed' => "Deposit Closed ({$number})",
            'rejected' => "Deposit Application Update ({$number})",
            default => "Deposit Account Details ({$number})",
        };

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "{$this->societyName} — {$subjectSuffix}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.deposit_details',
            text: 'emails.deposit_details_text',
            with: [
                'deposit' => $this->deposit,
                'eventType' => $this->eventType,
                'customMessage' => $this->customMessage,
                'societyName' => $this->societyName,
                'eyebrow' => $this->eyebrow,
                'headline' => $this->headline,
                'introText' => $this->introText,
                'nextDueInstallment' => $this->nextDueInstallment,
                'kspDetails' => $this->kspDetails,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
