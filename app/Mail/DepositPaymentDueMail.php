<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Deposit;
use App\Models\DepositCollection;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class DepositPaymentDueMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public string $societyName;

    public float $totalOutstanding;

    public ?Carbon $nearestDueDate = null;

    public int $daysDifference = 0;

    public string $eyebrow;

    public string $headline;

    public string $urgencyColor;

    public string $urgencyBg;

    public string $urgencyBorder;

    /**
     * @param  Collection<int, DepositCollection>  $installments
     */
    public function __construct(
        public Deposit $deposit,
        public Collection $installments,
        public string $reminderMode = 'upcoming',
        public ?string $customMessage = null,
        ?CarbonInterface $referenceDate = null,
    ) {
        $this->deposit->loadMissing(['customer', 'lead', 'branch', 'agent.rank', 'scheme']);
        $this->installments = $installments->sortBy('due_date')->values();
        $this->societyName = $this->resolveSocietyName();

        $this->totalOutstanding = round((float) $this->installments->sum(fn (DepositCollection $c): float => $c->outstanding_amount), 2);
        $todayString = $referenceDate
            ? Carbon::instance($referenceDate)->toDateString()
            : Carbon::today()->toDateString();
        $today = Carbon::createFromFormat('Y-m-d', $todayString, 'UTC')->startOfDay();

        $first = $this->installments->first();
        if ($first && $first->due_date) {
            $this->nearestDueDate = Carbon::createFromFormat('Y-m-d', $first->due_date->toDateString(), 'UTC')->startOfDay();
            $this->daysDifference = (int) $today->diffInDays($this->nearestDueDate, false);
        }

        if ($this->reminderMode === 'overdue') {
            $this->eyebrow = 'PAYMENT REMINDER • OVERDUE INSTALLMENT';
            $this->headline = 'Deposit Payment Overdue';
            $this->urgencyColor = '#B91C1C';
            $this->urgencyBg = '#FEF2F2';
            $this->urgencyBorder = '#FECACA';
        } elseif ($this->reminderMode === 'due_today') {
            $this->eyebrow = 'PAYMENT REMINDER • DUE TODAY';
            $this->headline = 'Deposit Payment Due Today';
            $this->urgencyColor = '#B45309';
            $this->urgencyBg = '#FFFBEB';
            $this->urgencyBorder = '#FDE68A';
        } else {
            $this->eyebrow = 'PAYMENT REMINDER • UPCOMING DUE';
            $this->headline = 'Upcoming Deposit Payment Due';
            $this->urgencyColor = '#0D7A43';
            $this->urgencyBg = '#ECFDF5';
            $this->urgencyBorder = '#A7F3D0';
        }
    }

    public function envelope(): Envelope
    {
        $depNum = (string) $this->deposit->deposit_number;
        $label = match ($this->reminderMode) {
            'overdue' => "Overdue Payment Reminder — {$depNum}",
            'due_today' => "Payment Due Today — {$depNum}",
            default => "Upcoming Payment Reminder — {$depNum}",
        };

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "{$this->societyName} — {$label}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.deposit_payment_due',
            text: 'emails.deposit_payment_due_text',
            with: [
                'deposit' => $this->deposit,
                'installments' => $this->installments,
                'reminderMode' => $this->reminderMode,
                'customMessage' => $this->customMessage,
                'societyName' => $this->societyName,
                'totalOutstanding' => $this->totalOutstanding,
                'nearestDueDate' => $this->nearestDueDate,
                'daysDifference' => $this->daysDifference,
                'eyebrow' => $this->eyebrow,
                'headline' => $this->headline,
                'urgencyColor' => $this->urgencyColor,
                'urgencyBg' => $this->urgencyBg,
                'urgencyBorder' => $this->urgencyBorder,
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
