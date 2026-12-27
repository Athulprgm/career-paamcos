<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Commission;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CommissionStatusMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public string $societyName;

    public string $eyebrow;

    public string $headline;

    public string $introText;

    public function __construct(
        public Commission $commission,
        public string $eventType = 'paid',
        public ?string $customMessage = null,
    ) {
        $this->commission->loadMissing(['agent.rank', 'customer', 'deposit.scheme', 'branch', 'payer', 'approver']);
        $this->societyName = $this->resolveSocietyName();

        [$this->eyebrow, $this->headline, $this->introText] = match ($this->eventType) {
            'approved' => [
                'COMMISSION UPDATE • APPROVED',
                'Commission Approved',
                'Your commission entry has been verified and approved by the society.',
            ],
            'payable' => [
                'COMMISSION UPDATE • READY FOR PAYOUT',
                'Commission Ready for Payout',
                'Your commission is now marked as payable and scheduled for disbursement.',
            ],
            'rejected' => [
                'COMMISSION UPDATE • REJECTED',
                'Commission Entry Rejected',
                'Your commission entry could not be approved. Please see the remarks below.',
            ],
            'paid' => [
                'COMMISSION SETTLEMENT • PAYOUT CONFIRMED',
                'Commission Paid',
                'Your commission payout has been processed and settled. Please keep this statement for your records.',
            ],
            default => [
                'COMMISSION STATEMENT • SUMMARY',
                'Commission Details',
                'Here is the summary of your commission record for your reference.',
            ],
        };
    }

    public function envelope(): Envelope
    {
        $commNum = (string) $this->commission->commission_number;
        $label = match ($this->eventType) {
            'approved' => "Commission Approved ({$commNum})",
            'payable' => "Commission Payable ({$commNum})",
            'rejected' => "Commission Update ({$commNum})",
            'paid' => "Commission Payout Confirmed ({$commNum})",
            default => "Commission Details ({$commNum})",
        };

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "{$this->societyName} — {$label}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.commission_status',
            text: 'emails.commission_status_text',
            with: [
                'commission' => $this->commission,
                'eventType' => $this->eventType,
                'customMessage' => $this->customMessage,
                'societyName' => $this->societyName,
                'eyebrow' => $this->eyebrow,
                'headline' => $this->headline,
                'introText' => $this->introText,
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
