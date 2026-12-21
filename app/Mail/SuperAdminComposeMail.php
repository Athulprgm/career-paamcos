<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Address as SymfonyAddress;
use Symfony\Component\Mime\Email;

class SuperAdminComposeMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{path: string, name: string, mime: string}>  $attachmentFiles
     */
    public function __construct(
        public string $fromAddress,
        public string $fromName,
        public string $subjectText,
        public string $bodyHtml,
        public string $bodyText,
        public ?string $inReplyTo = null,
        public ?string $referencesHeader = null,
        public array $attachmentFiles = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->fromAddress, $this->fromName),
            subject: $this->subjectText,
        );
    }

    public function headers(): Headers
    {
        $textHeaders = [];
        if ($this->inReplyTo !== null && trim($this->inReplyTo) !== '') {
            $textHeaders['In-Reply-To'] = trim($this->inReplyTo);
        }
        if ($this->referencesHeader !== null && trim($this->referencesHeader) !== '') {
            $textHeaders['References'] = trim($this->referencesHeader);
        }

        return new Headers(
            text: $textHeaders,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin_compose',
            text: 'emails.superadmin_compose_text',
            with: [
                'bodyHtml' => $this->bodyHtml,
                'bodyText' => $this->bodyText,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $items = [];
        foreach ($this->attachmentFiles as $file) {
            $items[] = Attachment::fromPath($file['path'])
                ->as($file['name'])
                ->withMime($file['mime']);
        }

        return $items;
    }

    /**
     * Build a standalone RFC822 MIME string for IMAP Sent folder archiving.
     *
     * @param  list<string>  $toEmails
     * @param  list<string>  $ccEmails
     * @param  list<string>  $bccEmails
     */
    public function toRawMime(array $toEmails, array $ccEmails = [], array $bccEmails = []): string
    {
        $email = (new Email)
            ->from(new SymfonyAddress($this->fromAddress, $this->fromName))
            ->to(...$toEmails)
            ->subject($this->subjectText)
            ->html($this->bodyHtml)
            ->text($this->bodyText);

        if (! empty($ccEmails)) {
            $email->cc(...$ccEmails);
        }
        if (! empty($bccEmails)) {
            $email->bcc(...$bccEmails);
        }
        if ($this->inReplyTo !== null && trim($this->inReplyTo) !== '') {
            $email->getHeaders()->addTextHeader('In-Reply-To', trim($this->inReplyTo));
        }
        if ($this->referencesHeader !== null && trim($this->referencesHeader) !== '') {
            $email->getHeaders()->addTextHeader('References', trim($this->referencesHeader));
        }
        foreach ($this->attachmentFiles as $file) {
            if (is_file($file['path'])) {
                $email->attachFromPath($file['path'], $file['name'], $file['mime']);
            }
        }

        return $email->toString();
    }
}
