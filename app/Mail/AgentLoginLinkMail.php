<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Agent;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AgentLoginLinkMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public function __construct(
        public Agent $agent,
        public string $loginLink,
        public ?CarbonInterface $expiresAt = null
    ) {
        $this->expiresAt = $expiresAt ?? now()->addDays(7);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $appName = config('app.name', 'Pristine Agro');

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "Your Direct Agent Portal Login Link — {$appName}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.agent_login_link',
            text: 'emails.agent_login_link_text',
            with: [
                'agent' => $this->agent,
                'loginLink' => $this->loginLink,
                'expiresAt' => $this->expiresAt,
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
