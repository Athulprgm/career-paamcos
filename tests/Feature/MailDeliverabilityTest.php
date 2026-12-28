<?php

namespace Tests\Feature;

use App\Mail\AccountWelcomeMail;
use App\Mail\AgentLoginLinkMail;
use App\Mail\DepositDetailsMail;
use App\Mail\PigmiCollectionInvoiceMail;
use App\Mail\ResetPasswordMail;
use App\Mail\SharePurchaseInvoiceMail;
use App\Mail\SuperAdminComposeMail;
use App\Mail\TestEmail;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\PigmiCollection;
use App\Models\ShareTransaction;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailDeliverabilityTest extends TestCase
{
    public function test_smtp_and_superadmin_local_domains_never_default_to_localhost_when_sender_has_domain(): void
    {
        $smtpLocalDomain = (string) config('mail.mailers.smtp.local_domain');
        $superadminLocalDomain = (string) config('mail.mailers.superadmin.local_domain');

        if (str_contains((string) config('mail.from.address'), '@paamcos.in')) {
            $this->assertSame('paamcos.in', $smtpLocalDomain);
        }

        if (str_contains((string) config('superadmin_mail.from.address'), '@paamcos.in')) {
            $this->assertSame('paamcos.in', $superadminLocalDomain);
        }
    }

    public function test_transactional_mailables_include_plain_text_alternative_reply_to_and_auto_submitted_headers(): void
    {
        config([
            'mail.from.address' => 'contact@paamcos.in',
            'mail.from.name' => 'Pristine Agro',
            'mail.reply_to.address' => 'contact@paamcos.in',
            'mail.reply_to.name' => 'Pristine Agro Support',
        ]);

        $user = User::factory()->make([
            'name' => 'Test User',
            'email' => 'member@example.com',
        ]);
        $agent = new Agent([
            'name' => 'Agent One',
            'email' => 'agent@example.com',
            'agent_id' => 'AGT0001',
            'member_code' => 'AGT0001',
        ]);

        $mailables = [
            new AccountWelcomeMail(
                recipientName: 'Rahul Menon',
                accountType: 'Agent',
                loginEmail: 'rahul@example.com',
                rawPassword: 'TempPass#123',
                loginUrl: 'https://portal.paamcos.in/agent/login',
                identifier: 'AGT 2026 00147',
                roleOrRank: 'Associate'
            ),
            new AccountWelcomeMail(
                recipientName: 'Meera Patel',
                accountType: 'Staff Member',
                loginEmail: 'meera@example.com',
                rawPassword: 'TempPass#123',
                loginUrl: 'https://portal.paamcos.in/superadmin/login',
                identifier: 'EMP9901',
                branchName: 'Main Branch'
            ),
            new AgentLoginLinkMail($agent, 'https://portal.paamcos.in/agent/login'),
            new ResetPasswordMail($user, 'token-123', 'https://portal.paamcos.in/reset-password/token-123'),
            new TestEmail('Deliverability check'),
        ];

        foreach ($mailables as $mailable) {
            $content = $mailable->content();
            $this->assertNotNull($content->view, $mailable::class.' must define an HTML view.');
            $this->assertNotNull($content->text, $mailable::class.' must define a plain-text view to avoid MIME_HTML_ONLY spam flags.');

            $envelope = $mailable->envelope();
            $this->assertNotEmpty($envelope->replyTo, $mailable::class.' must include a Reply-To address.');
            $this->assertSame('contact@paamcos.in', $envelope->replyTo[0]->address);

            $headers = $mailable->headers();
            $this->assertSame('auto-generated', $headers->text['Auto-Submitted'] ?? null);
            $this->assertSame('OOF, AutoReply', $headers->text['X-Auto-Response-Suppress'] ?? null);

            $renderedText = view($content->text, $content->with)->render();
            $this->assertNotEmpty(trim($renderedText), $mailable::class.' plain-text body must not be empty.');
        }

        $pigmiMailable = new PigmiCollectionInvoiceMail(new PigmiCollection([
            'collection_number' => 'PIG-001',
            'amount' => 500,
            'ledger_after_balance' => 1500,
        ]));
        $this->assertSame('emails.pigmi_collection_invoice_text', $pigmiMailable->content()->text);
        $this->assertSame('auto-generated', $pigmiMailable->headers()->text['Auto-Submitted'] ?? null);

        $shareTx = new ShareTransaction([
            'transaction_number' => 'SHR-001',
            'shares_count' => 10,
            'share_price' => 100,
            'amount' => 1000,
            'payment_mode' => 'cash',
            'balance_after_shares' => 10,
            'holder_type' => 'Customer',
        ]);
        $shareTx->id = 1;
        $shareMailable = new SharePurchaseInvoiceMail($shareTx);
        $this->assertSame('emails.share_purchase_invoice_text', $shareMailable->content()->text);
        $this->assertSame('auto-generated', $shareMailable->headers()->text['Auto-Submitted'] ?? null);
    }

    public function test_agent_welcome_email_omits_external_font_imports_hidden_1px_preheaders_and_heavy_stock_photos(): void
    {
        $mailable = new AccountWelcomeMail(
            recipientName: 'Rahul Menon',
            accountType: 'Agent',
            loginEmail: 'rahul.menon@example.com',
            rawPassword: 'Mc#4821xQ',
            loginUrl: 'http://localhost:8000/agent/login',
            identifier: 'AGT 2026 00147',
            roleOrRank: 'Associate'
        );

        $html = $mailable->render();

        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('color: #ECECEC; line-height: 1px;', $html);
        $this->assertStringNotContainsString('hero-advisor.jpg', $html);
        $this->assertStringNotContainsString('service-deposits.jpg', $html);
        $this->assertStringNotContainsString('service-advisory.jpg', $html);
        $this->assertStringNotContainsString('>localhost</a>', $html);
        $this->assertStringContainsString('paamcos.in', $html);
    }

    public function test_superadmin_compose_view_wraps_fragments_in_valid_html_document(): void
    {
        $mailable = new SuperAdminComposeMail(
            fromAddress: 'contact@paamcos.in',
            fromName: 'PAAMCOS',
            subjectText: 'Member Inquiry',
            bodyHtml: '<p>Hello member, thank you for contacting us.</p>',
            bodyText: 'Hello member, thank you for contacting us.',
        );

        $html = $mailable->render();

        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('<body', $html);
        $this->assertStringContainsString('Hello member, thank you for contacting us.', $html);
    }

    public function test_sent_mail_generates_multipart_alternative_with_text_and_html(): void
    {
        Mail::fake();

        Mail::to('recipient@example.com')->send(new TestEmail('Deliverability check'));

        Mail::assertSent(TestEmail::class, function (TestEmail $mail): bool {
            return $mail->hasTo('recipient@example.com')
                && $mail->content()->text === 'emails.test_text';
        });
    }

    public function test_transactional_emails_use_official_bank_logo_and_omit_leaking_head_titles(): void
    {
        $deposit = new Deposit([
            'deposit_number' => 'DEP20260099',
            'deposit_type' => 'FD',
            'amount' => 25000,
            'maturity_amount' => 27500,
            'status' => 'active',
        ]);
        $deposit->setRelation('customer', new Customer(['name' => 'JAYAPRAKASHAN']));
        $deposit->setRelation('collections', collect());

        $depositMail = new DepositDetailsMail($deposit, 'details');
        $agentWelcomeMail = new AccountWelcomeMail(
            recipientName: 'Rahul Menon',
            accountType: 'Agent',
            loginEmail: 'rahul.menon@example.com',
            rawPassword: 'Mc#4821xQ',
            loginUrl: 'https://portal.paamcos.in/agent/login',
            identifier: 'AGT 2026 00147',
            roleOrRank: 'Associate',
            magicLoginUrl: 'https://portal.paamcos.in/agent/magic-login/signed'
        );
        $pigmiMail = new PigmiCollectionInvoiceMail(new PigmiCollection([
            'collection_number' => 'PIG-102',
            'amount' => 1000,
            'ledger_after_balance' => 3000,
        ]));
        $testMail = new TestEmail('Logo verification');

        $depositHtml = $depositMail->render();
        $agentHtml = $agentWelcomeMail->render();
        $pigmiHtml = $pigmiMail->render();
        $testHtml = $testMail->render();

        foreach ([$depositHtml, $agentHtml, $pigmiHtml, $testHtml] as $renderedHtml) {
            $this->assertStringContainsString('images/mail/real-bank-logo.png', $renderedHtml);
            $this->assertStringNotContainsString('images/mail/brand-mark.png', $renderedHtml);
            $this->assertStringNotContainsString('<title>', strtolower($renderedHtml));
        }

        $this->assertStringContainsString('here is the complete summary of your deposit account', $depositHtml);
        $this->assertStringContainsString('>ACTIVE<', $depositHtml);
        $this->assertStringContainsString('href="https://portal.paamcos.in/agent/magic-login/signed"', $agentHtml);
    }
}
