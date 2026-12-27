<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\DepositCollectionSubmission;
use App\Services\CurrencyFormatter;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DepositCollectionReceiptMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public string $societyName;

    public string $amountInWords;

    public function __construct(
        public DepositCollectionSubmission $submission,
        public ?string $customMessage = null,
    ) {
        $this->submission->loadMissing(['deposit', 'scheme', 'customer', 'agent', 'branch', 'verifiedBy']);
        $this->societyName = $this->resolveSocietyName();
        $this->amountInWords = CurrencyFormatter::toWords((float) $this->submission->amount, true);
    }

    public function envelope(): Envelope
    {
        $receipt = (string) ($this->submission->receipt_number ?: $this->submission->collection_number);

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "{$this->societyName} — Deposit Payment Receipt ({$receipt})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.deposit_collection_receipt',
            text: 'emails.deposit_collection_receipt_text',
            with: [
                'submission' => $this->submission,
                'customMessage' => $this->customMessage,
                'societyName' => $this->societyName,
                'amountInWords' => $this->amountInWords,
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
