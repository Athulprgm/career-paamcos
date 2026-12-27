<?php

namespace App\Mail;

use App\Mail\Concerns\HasTransactionalHeaders;
use App\Models\Agent;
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

class AgentDueDigestMail extends Mailable
{
    use HasTransactionalHeaders, Queueable, SerializesModels;

    public string $societyName;

    public string $reportDate;

    public float $totalUpcoming;

    public float $totalOverdue;

    /**
     * @param  Collection<int, DepositCollection>  $upcomingInstallments
     * @param  Collection<int, DepositCollection>  $overdueInstallments
     */
    public function __construct(
        public Agent $agent,
        public Collection $upcomingInstallments,
        public Collection $overdueInstallments,
        ?CarbonInterface $referenceDate = null,
        public ?string $customMessage = null,
    ) {
        $this->societyName = $this->resolveSocietyName();
        $this->reportDate = ($referenceDate ? Carbon::parse($referenceDate) : Carbon::today())->format('d M Y');
        $this->upcomingInstallments = $upcomingInstallments->sortBy('due_date')->values();
        $this->overdueInstallments = $overdueInstallments->sortBy('due_date')->values();
        $this->totalUpcoming = round((float) $this->upcomingInstallments->sum(fn (DepositCollection $c): float => $c->outstanding_amount), 2);
        $this->totalOverdue = round((float) $this->overdueInstallments->sum(fn (DepositCollection $c): float => $c->outstanding_amount), 2);
    }

    public function envelope(): Envelope
    {
        $totalCount = $this->upcomingInstallments->count() + $this->overdueInstallments->count();

        return new Envelope(
            replyTo: $this->resolveReplyToAddresses(),
            subject: "{$this->societyName} — Daily Collection Digest ({$totalCount} Due / Overdue) — {$this->reportDate}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.agent_due_digest',
            text: 'emails.agent_due_digest_text',
            with: [
                'agent' => $this->agent,
                'upcomingInstallments' => $this->upcomingInstallments,
                'overdueInstallments' => $this->overdueInstallments,
                'societyName' => $this->societyName,
                'reportDate' => $this->reportDate,
                'totalUpcoming' => $this->totalUpcoming,
                'totalOverdue' => $this->totalOverdue,
                'customMessage' => $this->customMessage,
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
