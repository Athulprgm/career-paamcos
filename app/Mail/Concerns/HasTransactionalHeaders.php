<?php

namespace App\Mail\Concerns;

use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Headers;

trait HasTransactionalHeaders
{
    /**
     * Resolve the configured Reply-To addresses for transactional emails.
     *
     * @return list<Address>
     */
    protected function resolveReplyToAddresses(): array
    {
        $address = trim((string) config('mail.reply_to.address', config('mail.from.address', '')));
        if ($address === '' || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return [];
        }

        $name = trim((string) config('mail.reply_to.name', config('mail.from.name', config('app.name', ''))));

        return [new Address($address, $name !== '' ? $name : null)];
    }

    /**
     * Add RFC 3834 transactional auto-generated headers to prevent auto-reply loops
     * and improve mailbox deliverability.
     */
    public function headers(): Headers
    {
        return new Headers(
            text: [
                'Auto-Submitted' => 'auto-generated',
                'X-Auto-Response-Suppress' => 'OOF, AutoReply',
            ],
        );
    }
}
