<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\PigmiCollection;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PigmiCollectionInvoiceMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public function __construct(
        public PigmiCollection $collection
    ) {}

    public function envelope(): Envelope
    {
        $receipt = $this->collection->receipt_number ?? $this->collection->collection_number;

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: 'Pigmi Collection Receipt & Invoice — '.$receipt,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.pigmi_collection_invoice',
            text: 'emails.pigmi_collection_invoice_text',
        );
    }
}
