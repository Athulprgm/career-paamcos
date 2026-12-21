<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TestEmail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(public ?string $customNote = null) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: 'Test Email - '.config('app.name', 'Pristine Agro').' Mail Delivery System',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.test',
            text: 'emails.test_text',
            with: [
                'note' => $this->customNote,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
