<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Setting;
use App\Models\ShareAccount;
use App\Models\ShareTransaction;
use App\Services\CurrencyFormatter;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class SharePurchaseInvoiceMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public string $invoiceUrl;

    public string $certificateUrl;

    public ?string $shareCardUrl;

    public string $amountInWords;

    public function __construct(
        public ShareTransaction $transaction
    ) {
        $this->transaction->loadMissing(['shareAccount', 'agent', 'customer.agent', 'branch', 'approver']);

        $agentId = $this->transaction->holder_type === ShareAccount::HOLDER_AGENT
            ? (int) ($this->transaction->agent_id ?? 0)
            : (int) ($this->transaction->customer?->agent_id ?? $this->transaction->shareAccount?->introduced_by_agent_id ?? 0);

        if ($agentId > 0) {
            $this->invoiceUrl = URL::temporarySignedRoute(
                'shares.signed.receipt',
                now()->addDays(7),
                ['shareTransaction' => $this->transaction->id, 'agent_id' => $agentId]
            );
            $this->certificateUrl = URL::temporarySignedRoute(
                'shares.signed.certificate',
                now()->addDays(7),
                ['shareTransaction' => $this->transaction->id, 'agent_id' => $agentId]
            );
            $this->shareCardUrl = $this->transaction->holder_type === ShareAccount::HOLDER_AGENT
                ? URL::temporarySignedRoute('shares.signed.card', now()->addDays(7), ['agent' => $agentId])
                : null;
        } else {
            $this->invoiceUrl = route('admin.shares.transactions.receipt', $this->transaction->id);
            $this->certificateUrl = route('admin.shares.transactions.certificate', $this->transaction->id);
            $this->shareCardUrl = null;
        }

        $this->amountInWords = CurrencyFormatter::toWords((float) $this->transaction->amount, true);
    }

    public function envelope(): Envelope
    {
        $appName = config('app.name', 'Pristine Agro');
        try {
            if (Schema::hasTable('settings')) {
                $appName = (string) (Setting::get('society.name', $appName) ?: $appName);
            }
        } catch (\Throwable $e) {
            // Use config fallback
        }

        $invoiceNo = (string) ($this->transaction->receipt_number ?: $this->transaction->transaction_number);

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "{$appName} — Share Purchase Invoice ({$invoiceNo}) & Allotment Certificate",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.share_purchase_invoice',
            text: 'emails.share_purchase_invoice_text',
            with: [
                'transaction' => $this->transaction,
                'invoiceUrl' => $this->invoiceUrl,
                'certificateUrl' => $this->certificateUrl,
                'shareCardUrl' => $this->shareCardUrl,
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
