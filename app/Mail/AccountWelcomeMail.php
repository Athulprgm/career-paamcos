<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Schema;

class AccountWelcomeMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public string $recipientName,
        public string $accountType,
        public string $loginEmail,
        public string $rawPassword,
        public ?string $loginUrl = null,
        public ?string $identifier = null,
        public ?string $branchName = null,
        public ?string $roleOrRank = null,
        public ?string $customMessage = null,
        public ?string $magicLoginUrl = null,
        public ?string $sponsorName = null,
        public ?string $joiningDate = null
    ) {
        $isAgent = str_contains(strtolower($this->accountType), 'agent');
        $this->loginUrl = $loginUrl ?: ($isAgent ? route('agent.login') : url('/superadmin/login'));
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $isAgent = str_contains(strtolower($this->accountType), 'agent');
        $appName = config('app.name', 'Pristine Agro');
        try {
            if (Schema::hasTable('settings')) {
                $shortName = (string) Setting::get('society.short_name', '');
                if ($shortName !== '') {
                    $appName = $shortName;
                }
            }
        } catch (\Throwable $e) {
            // Use config fallback
        }

        $subject = $isAgent
            ? "Welcome to {$appName} — Your Agent Account is Ready"
            : "Welcome to {$appName} — Your {$this->accountType} Account Details";

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: $subject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $isAgent = str_contains(strtolower($this->accountType), 'agent');
        $view = $isAgent ? 'emails.agent_welcome' : 'emails.welcome_credentials';
        $textView = $isAgent ? 'emails.agent_welcome_text' : 'emails.welcome_credentials_text';

        return new Content(
            view: $view,
            text: $textView,
            with: [
                'recipientName' => $this->recipientName,
                'accountType' => $this->accountType,
                'loginEmail' => $this->loginEmail,
                'rawPassword' => $this->rawPassword,
                'loginUrl' => $this->loginUrl,
                'identifier' => $this->identifier,
                'branchName' => $this->branchName,
                'roleOrRank' => $this->roleOrRank,
                'customMessage' => $this->customMessage,
                'magicLoginUrl' => $this->magicLoginUrl,
                'sponsorName' => $this->sponsorName,
                'joiningDate' => $this->joiningDate,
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
