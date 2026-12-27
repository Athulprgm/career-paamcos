<?php

namespace App\Mail\Concerns;

use App\Models\Setting;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\Schema;

trait HasTransactionalHeaders
{
    /**
     * Resolve society or app display name safely for email subjects and bodies.
     */
    protected function resolveSocietyName(): string
    {
        $fallback = (string) config('app.name', 'Pristine Agro');

        try {
            if (Schema::hasTable('settings')) {
                return (string) (Setting::get('society.name', $fallback) ?: $fallback);
            }
        } catch (\Throwable $e) {
            // Use config fallback during isolated renders
        }

        return $fallback;
    }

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
