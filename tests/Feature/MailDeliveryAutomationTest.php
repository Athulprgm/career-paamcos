<?php

namespace Tests\Feature;

use App\Mail\AgentDueDigestMail;
use App\Mail\CommissionStatusMail;
use App\Mail\DepositCollectionReceiptMail;
use App\Mail\DepositDetailsMail;
use App\Mail\DepositMaturityReminderMail;
use App\Mail\DepositPaymentDueMail;
use App\Mail\TestEmail;
use App\Models\Agent;
use App\Models\Branch;
use App\Models\CareerLevel;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositCollection;
use App\Models\DepositCollectionSubmission;
use App\Models\DepositScheme;
use App\Models\MailDeliveryLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\DepositSchemeCollectionService;
use App\Services\MailDeliveryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class MailDeliveryAutomationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected User $branchAdmin;

    protected Branch $branch;

    protected Agent $agent;

    protected Customer $customer;

    protected DepositScheme $scheme;

    protected Deposit $deposit;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Setting::clearRuntimeCache();

        config([
            'mail.from.address' => 'contact@paamcos.in',
            'mail.from.name' => 'Pristine Agro',
            'mail.reply_to.address' => 'contact@paamcos.in',
            'mail.reply_to.name' => 'Pristine Agro Support',
        ]);

        $saRole = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'status' => 'active']);
        $baRole = Role::firstOrCreate(['slug' => 'branch_admin'], ['name' => 'Branch Admin', 'status' => 'active']);
        $agRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $rank = CareerLevel::firstOrCreate(
            ['level' => 1],
            ['name' => 'Facilitator', 'code' => 'FACILITATOR', 'sort_order' => 1, 'status' => 'active']
        );

        $this->branch = Branch::create([
            'name' => 'Mail Test Branch',
            'code' => 'MTB'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'Mail Super Admin',
            'email' => 'mail_sa_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->superAdmin->roles()->attach($saRole->id);

        $this->branchAdmin = User::create([
            'name' => 'Mail Branch Admin',
            'email' => 'mail_ba_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $this->branchAdmin->roles()->attach($baRole->id);

        $agentUser = User::create([
            'name' => 'Mail Field Agent',
            'email' => 'mail_ag_'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
        ]);
        $agentUser->roles()->attach($agRole->id);

        $this->agent = Agent::create([
            'user_id' => $agentUser->id,
            'branch_id' => $this->branch->id,
            'rank_id' => $rank->id,
            'name' => 'Mail Field Agent',
            'email' => $agentUser->email,
            'phone' => '9800003333',
            'joining_date' => Carbon::today()->toDateString(),
            'status' => 'active',
        ]);

        $this->customer = Customer::create([
            'customer_number' => 'MCUST'.Str::upper(Str::random(5)),
            'name' => 'Priya Nair',
            'customer_type' => 'individual',
            'email' => 'priya.nair@example.com',
            'mobile' => '9800004444',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->scheme = DepositScheme::create([
            'name' => 'Mail RD Scheme '.Str::random(4),
            'code' => 'MRD'.Str::upper(Str::random(4)),
            'scheme_type' => 'RD',
            'collection_frequency' => 'MONTHLY',
            'min_amount' => 100,
            'max_amount' => 1000000,
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'interest_rate' => 8.50,
            'status' => DepositScheme::STATUS_ACTIVE,
        ]);

        $this->deposit = Deposit::create([
            'deposit_number' => 'MDEP'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $this->scheme->id,
            'deposit_type' => 'RD',
            'amount' => 5000,
            'start_date' => Carbon::today()->subMonths(2)->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 8.50,
            'maturity_date' => Carbon::today()->addDays(7)->toDateString(),
            'maturity_amount' => 62500,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);
    }

    public function test_new_mailables_render_html_plain_text_and_transactional_headers(): void
    {
        $installment = DepositCollection::create([
            'deposit_id' => $this->deposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'installment_number' => 1,
            'due_date' => Carbon::today()->addDays(3)->toDateString(),
            'due_amount' => 5000,
            'paid_amount' => 0,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $submission = DepositCollectionSubmission::create([
            'collection_number' => 'DCS'.Str::upper(Str::random(6)),
            'receipt_number' => 'RCPT-TEST-001',
            'deposit_id' => $this->deposit->id,
            'deposit_scheme_id' => $this->scheme->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'amount' => 5000,
            'collection_date' => Carbon::today()->toDateString(),
            'payment_method' => DepositCollectionSubmission::METHOD_CASH,
            'collection_mode' => DepositCollectionSubmission::MODE_CURRENT,
            'status' => DepositCollectionSubmission::STATUS_VERIFIED,
            'ledger_after_balance' => 10000,
            'verified_at' => now(),
        ]);

        $commission = Commission::create([
            'commission_number' => 'COM'.Str::upper(Str::random(6)),
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $this->deposit->id,
            'period' => now()->format('Y-m'),
            'base_amount' => 5000,
            'rate' => 5,
            'calculated_amount' => 250,
            'commission_amount' => 250,
            'status' => Commission::STATUS_PAID,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_method' => 'BANK_TRANSFER',
        ]);

        $mailables = [
            new DepositDetailsMail($this->deposit, 'details', 'Welcome note'),
            new DepositPaymentDueMail($this->deposit, collect([$installment]), 'upcoming', 'Please pay soon'),
            new DepositMaturityReminderMail($this->deposit, 'Visit branch for renewal'),
            new DepositCollectionReceiptMail($submission, 'Receipt note'),
            new AgentDueDigestMail($this->agent, collect([$installment]), collect(), Carbon::today()),
            new CommissionStatusMail($commission, 'paid', 'Settled via NEFT'),
        ];

        foreach ($mailables as $mailable) {
            $content = $mailable->content();
            $this->assertNotNull($content->view, $mailable::class.' requires HTML view');
            $this->assertNotNull($content->text, $mailable::class.' requires plain-text view');

            $html = $mailable->render();
            $this->assertStringContainsString($this->customer->name === 'Priya Nair' && ! $mailable instanceof AgentDueDigestMail && ! $mailable instanceof CommissionStatusMail ? 'Priya Nair' : $this->agent->name, $html);
            $this->assertStringNotContainsString('fonts.googleapis.com', $html);

            $text = view($content->text, $content->with)->render();
            $this->assertNotEmpty(trim($text), $mailable::class.' plain-text must not be empty');

            $envelope = $mailable->envelope();
            $this->assertNotEmpty($envelope->replyTo);
            $this->assertSame('contact@paamcos.in', $envelope->replyTo[0]->address);

            $headers = $mailable->headers();
            $this->assertSame('auto-generated', $headers->text['Auto-Submitted'] ?? null);
            $this->assertSame('OOF, AutoReply', $headers->text['X-Auto-Response-Suppress'] ?? null);
        }
    }

    public function test_deposit_lifecycle_sends_automatic_emails_when_enabled_and_skips_when_disabled(): void
    {
        $pendingDeposit = Deposit::create([
            'deposit_number' => 'MLIF'.Str::upper(Str::random(6)),
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $this->scheme->id,
            'deposit_type' => 'RD',
            'amount' => 2000,
            'start_date' => Carbon::today()->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 8.0,
            'maturity_date' => Carbon::today()->addYear()->toDateString(),
            'maturity_amount' => 25000,
            'status' => Deposit::STATUS_PENDING_APPROVAL,
            'created_by' => $this->superAdmin->id,
        ]);

        // Enabled by default
        $this->actingAs($this->superAdmin)
            ->post(route('admin.deposits.approve', $pendingDeposit))
            ->assertRedirect();

        Mail::assertSent(DepositDetailsMail::class, function (DepositDetailsMail $mail) use ($pendingDeposit): bool {
            return $mail->hasTo($this->customer->email)
                && $mail->hasCc($this->agent->email)
                && $mail->deposit->id === $pendingDeposit->id
                && $mail->eventType === 'approved';
        });

        $this->assertDatabaseHas('mail_delivery_logs', [
            'mail_type' => MailDeliveryLog::TYPE_DEPOSIT_LIFECYCLE,
            'trigger_type' => MailDeliveryLog::TRIGGER_AUTO,
            'recipient_email' => $this->customer->email,
            'related_type' => Deposit::class,
            'related_id' => $pendingDeposit->id,
            'status' => MailDeliveryLog::STATUS_SENT,
        ]);

        // Now disable lifecycle emails and verify activate skips email
        app(MailDeliveryService::class)->updateSettings(['lifecycle_emails_enabled' => false]);
        Mail::fake();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.deposits.activate', $pendingDeposit->fresh()))
            ->assertRedirect();

        Mail::assertNotSent(DepositDetailsMail::class);
    }

    public function test_deposit_collection_verification_sends_receipt_email_automatically(): void
    {
        $submission = DepositCollectionSubmission::create([
            'collection_number' => 'DCSV'.Str::upper(Str::random(6)),
            'deposit_id' => $this->deposit->id,
            'deposit_scheme_id' => $this->scheme->id,
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'amount' => 5000,
            'collection_date' => Carbon::today()->toDateString(),
            'payment_method' => DepositCollectionSubmission::METHOD_CASH,
            'collection_mode' => DepositCollectionSubmission::MODE_CURRENT,
            'status' => DepositCollectionSubmission::STATUS_PENDING,
            'created_by' => $this->agent->user_id,
        ]);

        app(DepositSchemeCollectionService::class)->verifySubmission($submission, $this->superAdmin, 'Verified cash');

        Mail::assertSent(DepositCollectionReceiptMail::class, function (DepositCollectionReceiptMail $mail) use ($submission): bool {
            return $mail->hasTo($this->customer->email) && $mail->submission->id === $submission->id;
        });
    }

    public function test_commission_payout_sends_email_and_approval_respects_setting(): void
    {
        $commission = Commission::create([
            'commission_number' => 'CMPY'.Str::upper(Str::random(6)),
            'agent_id' => $this->agent->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'deposit_id' => $this->deposit->id,
            'period' => now()->format('Y-m'),
            'base_amount' => 5000,
            'rate' => 4,
            'calculated_amount' => 200,
            'commission_amount' => 200,
            'status' => Commission::STATUS_PENDING,
        ]);

        $service = app(CommissionService::class);
        $service->approve($commission, $this->superAdmin);
        Mail::assertNotSent(CommissionStatusMail::class);

        $service->markPayable($commission->fresh(), $this->superAdmin);
        Mail::assertNotSent(CommissionStatusMail::class);

        $service->pay($commission->fresh(), [
            'payment_date' => Carbon::today()->toDateString(),
            'payment_method' => 'BANK_TRANSFER',
            'reference_number' => 'NEFT123456',
        ], $this->superAdmin);

        Mail::assertSent(CommissionStatusMail::class, function (CommissionStatusMail $mail) use ($commission): bool {
            return $mail->hasTo($this->agent->email)
                && $mail->commission->id === $commission->id
                && $mail->eventType === 'paid';
        });
    }

    public function test_scheduled_command_sends_due_overdue_maturity_digest_and_deduplicates(): void
    {
        $today = Carbon::today();

        // Installment due in 3 days (matches default [7, 3, 1, 0])
        DepositCollection::create([
            'deposit_id' => $this->deposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'installment_number' => 1,
            'due_date' => $today->copy()->addDays(3)->toDateString(),
            'due_amount' => 5000,
            'paid_amount' => 0,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        // Second customer deposit with an overdue installment (1 day overdue)
        $customer2 = Customer::create([
            'customer_number' => 'MCUST'.Str::upper(Str::random(5)),
            'name' => 'Arjun Das',
            'customer_type' => 'individual',
            'email' => 'arjun.das@example.com',
            'mobile' => '9800005555',
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        $overdueDeposit = Deposit::create([
            'deposit_number' => 'MOVR'.Str::upper(Str::random(6)),
            'customer_id' => $customer2->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'deposit_scheme_id' => $this->scheme->id,
            'deposit_type' => 'RD',
            'amount' => 3000,
            'start_date' => $today->copy()->subMonths(3)->toDateString(),
            'tenure' => 12,
            'tenure_unit' => 'MONTHS',
            'collection_frequency' => 'MONTHLY',
            'interest_rate' => 8.5,
            'maturity_date' => $today->copy()->addMonths(9)->toDateString(),
            'maturity_amount' => 38000,
            'status' => Deposit::STATUS_ACTIVE,
            'created_by' => $this->superAdmin->id,
        ]);

        DepositCollection::create([
            'deposit_id' => $overdueDeposit->id,
            'customer_id' => $customer2->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'installment_number' => 2,
            'due_date' => $today->copy()->subDay()->toDateString(),
            'due_amount' => 3000,
            'paid_amount' => 0,
            'status' => DepositCollection::STATUS_OVERDUE,
        ]);

        // First run sends upcoming due ($this->deposit), overdue ($overdueDeposit), maturity ($this->deposit in 7d), and agent digest
        $this->artisan('mail:send-scheduled-reminders', ['--date' => $today->toDateString()])
            ->assertSuccessful();

        Mail::assertSent(DepositPaymentDueMail::class, 2);
        Mail::assertSent(DepositPaymentDueMail::class, fn (DepositPaymentDueMail $m) => $m->deposit->id === $this->deposit->id && $m->reminderMode === 'upcoming');
        Mail::assertSent(DepositPaymentDueMail::class, fn (DepositPaymentDueMail $m) => $m->deposit->id === $overdueDeposit->id && $m->reminderMode === 'overdue');
        Mail::assertSent(DepositMaturityReminderMail::class, fn (DepositMaturityReminderMail $m) => $m->deposit->id === $this->deposit->id);
        Mail::assertSent(AgentDueDigestMail::class, fn (AgentDueDigestMail $m) => $m->agent->id === $this->agent->id);

        // Second run on same day skips duplicates
        Mail::fake();
        $this->artisan('mail:send-scheduled-reminders', ['--date' => $today->toDateString()])
            ->assertSuccessful();

        Mail::assertNothingSent();

        // --force resends cleanly
        $this->artisan('mail:send-scheduled-reminders', ['--date' => $today->toDateString(), '--force' => true, '--type' => 'maturity'])
            ->assertSuccessful();

        Mail::assertSent(DepositMaturityReminderMail::class, 1);
    }

    public function test_scheduled_flag_enforces_time_window_and_once_per_day_gate(): void
    {
        $service = app(MailDeliveryService::class);
        $service->updateSettings([
            'enabled' => true,
            'frequency' => 'daily',
            'send_time' => '10:30',
            'timezone' => 'Asia/Kolkata',
            'last_auto_run_at' => null,
        ]);

        // Before configured send time (09:15 IST)
        $this->assertFalse($service->shouldRunScheduledNow(Carbon::create(2026, 12, 21, 9, 15, 0, 'Asia/Kolkata')));

        // At/after configured send time (10:30 IST)
        $runAt = Carbon::create(2026, 12, 21, 10, 30, 0, 'Asia/Kolkata');
        $this->assertTrue($service->shouldRunScheduledNow($runAt));

        // After recording completion today, does not re-run
        $service->markAutoRunCompleted($runAt);
        $this->assertFalse($service->shouldRunScheduledNow(Carbon::create(2026, 12, 21, 11, 0, 0, 'Asia/Kolkata')));

        // Next day runs again
        $this->assertTrue($service->shouldRunScheduledNow(Carbon::create(2026, 12, 22, 10, 35, 0, 'Asia/Kolkata')));

        // Disabled flag stops scheduler
        $service->updateSettings(['enabled' => false]);
        $this->assertFalse($service->shouldRunScheduledNow(Carbon::create(2026, 12, 22, 12, 0, 0, 'Asia/Kolkata')));
    }

    public function test_super_admin_mail_delivery_ui_settings_manual_send_and_authorization(): void
    {
        // Branch Admin is strictly forbidden
        $this->actingAs($this->branchAdmin)
            ->get(route('superadmin.mail-delivery.index'))
            ->assertForbidden();

        $this->actingAs($this->branchAdmin)
            ->post(route('superadmin.mail-delivery.deposits.send', $this->deposit), [
                'mail_kind' => 'details',
                'email' => 'custom@example.com',
            ])
            ->assertForbidden();

        // Super Admin can view all 3 tabs and deposit show page
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.mail-delivery.index', ['tab' => 'dispatch']))
            ->assertOk()
            ->assertSee('Mail Delivery & Automation');

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.mail-delivery.index', ['tab' => 'settings']))
            ->assertOk()
            ->assertSee('Automatic Email Schedule');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.deposits.show', $this->deposit))
            ->assertOk()
            ->assertSee('Send Email')
            ->assertSee('Email Delivery History');

        // Super Admin updates settings
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.mail-delivery.settings.update'), [
                'enabled' => '1',
                'frequency' => 'weekdays',
                'weekly_day' => 1,
                'send_time' => '08:30',
                'timezone' => 'Asia/Kolkata',
                'due_reminders_enabled' => '1',
                'due_before_days' => '10, 5, 2, 0',
                'overdue_repeat_days' => 5,
                'maturity_reminders_enabled' => '1',
                'maturity_before_days' => '45, 15, 7, 0',
                'lifecycle_emails_enabled' => '1',
                'collection_receipt_emails_enabled' => '1',
                'commission_emails_enabled' => '1',
                'agent_due_digest_enabled' => '1',
                'cc_customer_agent' => '1',
            ])
            ->assertRedirect(route('superadmin.mail-delivery.index', ['tab' => 'settings']));

        $saved = app(MailDeliveryService::class)->getSettings();
        $this->assertSame('weekdays', $saved['frequency']);
        $this->assertSame('08:30', $saved['send_time']);
        $this->assertSame([10, 5, 2, 0], $saved['due_before_days']);
        $this->assertSame(5, $saved['overdue_repeat_days']);
        $this->assertSame([45, 15, 7, 0], $saved['maturity_before_days']);

        // Super Admin manually sends deposit details with custom email & CC agent
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.mail-delivery.deposits.send', $this->deposit), [
                'mail_kind' => 'details',
                'email' => 'custom.recipient@example.com',
                'custom_message' => 'Here is your requested statement.',
                'cc_agent' => '1',
            ])
            ->assertRedirect();

        Mail::assertSent(DepositDetailsMail::class, function (DepositDetailsMail $mail): bool {
            return $mail->hasTo('custom.recipient@example.com')
                && $mail->hasCc($this->agent->email)
                && $mail->customMessage === 'Here is your requested statement.';
        });

        // Bulk period dispatch for upcoming due installments
        $installment = DepositCollection::create([
            'deposit_id' => $this->deposit->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'agent_id' => $this->agent->id,
            'installment_number' => 1,
            'due_date' => Carbon::today()->addDays(4)->toDateString(),
            'due_amount' => 5000,
            'paid_amount' => 0,
            'status' => DepositCollection::STATUS_DUE,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.mail-delivery.send-bulk'), [
                'dispatch_type' => 'due_reminders',
                'from_date' => Carbon::today()->toDateString(),
                'to_date' => Carbon::today()->addDays(10)->toDateString(),
                'deposit_ids' => [$this->deposit->id],
                'custom_message' => 'Period reminder notice',
            ])
            ->assertRedirect();

        Mail::assertSent(DepositPaymentDueMail::class, function (DepositPaymentDueMail $mail) use ($installment): bool {
            return $mail->hasTo($this->customer->email)
                && $mail->installments->contains('id', $installment->id)
                && $mail->customMessage === 'Period reminder notice';
        });

        // Retry a failed log
        $failedLog = MailDeliveryLog::create([
            'mail_type' => MailDeliveryLog::TYPE_DEPOSIT_DETAILS,
            'trigger_type' => MailDeliveryLog::TRIGGER_MANUAL,
            'recipient_email' => 'retry.user@example.com',
            'recipient_name' => 'Retry User',
            'subject' => 'Retry test',
            'related_type' => Deposit::class,
            'related_id' => $this->deposit->id,
            'status' => MailDeliveryLog::STATUS_FAILED,
            'error_message' => 'Temporary SMTP timeout',
            'meta' => ['event_type' => 'details'],
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.mail-delivery.logs.retry', $failedLog))
            ->assertRedirect();

        Mail::assertSent(DepositDetailsMail::class, fn (DepositDetailsMail $m) => $m->hasTo('retry.user@example.com'));

        // Send test email from Mail Delivery panel
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.mail-delivery.send-test'), [
                'email' => 'diag@example.com',
                'note' => 'Smoke test',
            ])
            ->assertRedirect(route('superadmin.mail-delivery.index', ['tab' => 'logs']));

        Mail::assertSent(TestEmail::class, fn (TestEmail $m) => $m->hasTo('diag@example.com'));
    }
}
