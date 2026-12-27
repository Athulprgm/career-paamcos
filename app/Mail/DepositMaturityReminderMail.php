<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Deposit;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DepositMaturityReminderMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public string $societyName;

    public ?int $daysToMaturity = null;

    public string $headline;

    public string $eyebrow;

    public function __construct(
        public Deposit $deposit,
        public ?string $customMessage = null,
        ?CarbonInterface $referenceDate = null,
    ) {
        $this->deposit->loadMissing(['customer', 'lead', 'branch', 'agent.rank', 'scheme']);
        $this->societyName = $this->resolveSocietyName();

        $todayString = $referenceDate
            ? Carbon::instance($referenceDate)->toDateString()
            : Carbon::today()->toDateString();
        $today = Carbon::createFromFormat('Y-m-d', $todayString, 'UTC')->startOfDay();
        if ($this->deposit->maturity_date) {
            $matDate = Carbon::createFromFormat('Y-m-d', $this->deposit->maturity_date->toDateString(), 'UTC')->startOfDay();
            $this->daysToMaturity = (int) $today->diffInDays($matDate, false);
        }

        if ($this->daysToMaturity !== null && $this->daysToMaturity < 0) {
            $this->eyebrow = 'MATURITY NOTICE • SETTLEMENT DUE';
            $this->headline = 'Deposit Reached Maturity';
        } elseif ($this->daysToMaturity === 0) {
            $this->eyebrow = 'MATURITY NOTICE • MATURES TODAY';
            $this->headline = 'Your Deposit Matures Today';
        } else {
            $this->eyebrow = 'MATURITY REMINDER • UPCOMING MATURITY';
            $this->headline = 'Deposit Maturity Approaching';
        }
    }

    public function envelope(): Envelope
    {
        $depNum = (string) $this->deposit->deposit_number;
        $label = match (true) {
            $this->daysToMaturity === 0 => "Deposit Matures Today ({$depNum})",
            $this->daysToMaturity !== null && $this->daysToMaturity < 0 => "Deposit Maturity Settlement Notice ({$depNum})",
            $this->daysToMaturity !== null => "Deposit Maturing in {$this->daysToMaturity} Day(s) ({$depNum})",
            default => "Deposit Maturity Reminder ({$depNum})",
        };

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "{$this->societyName} — {$label}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.deposit_maturity_reminder',
            text: 'emails.deposit_maturity_reminder_text',
            with: [
                'deposit' => $this->deposit,
                'customMessage' => $this->customMessage,
                'societyName' => $this->societyName,
                'daysToMaturity' => $this->daysToMaturity,
                'headline' => $this->headline,
                'eyebrow' => $this->eyebrow,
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
