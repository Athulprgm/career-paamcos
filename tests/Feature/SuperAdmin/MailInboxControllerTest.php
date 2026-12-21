<?php

namespace Tests\Feature\SuperAdmin;

use App\Mail\SuperAdminComposeMail;
use App\Models\Role;
use App\Models\User;
use App\Services\SuperAdminMail\ImapClientService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MailInboxControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('superadmin_mail.username', 'contact@paamcos.in');
        config()->set('superadmin_mail.password', 'test-secret');
        config()->set('superadmin_mail.from.address', 'contact@paamcos.in');
        config()->set('superadmin_mail.from.name', 'PAAMCOS');
        config()->set('superadmin_mail.imap.host', 'mail.paamcos.in');
    }

    public function test_guest_is_redirected_to_superadmin_login(): void
    {
        $response = $this->get(route('superadmin.mail.index'));

        $response->assertRedirect(route('superadmin.login'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonSuperAdminRoles(): array
    {
        return [
            'branch admin' => ['admin'],
            'agent' => ['agent'],
            'staff' => ['staff'],
        ];
    }

    #[DataProvider('nonSuperAdminRoles')]
    public function test_non_superadmin_cannot_access_mail_inbox(string $roleSlug): void
    {
        $user = $this->createUserWithRole($roleSlug);

        $this->actingAs($user)
            ->get(route('superadmin.mail.index'))
            ->assertForbidden();
    }

    public function test_superadmin_can_view_gmail_inbox_and_read_message(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $folders = $this->sampleFolders();

        $mockImap = Mockery::mock(ImapClientService::class)->makePartial();
        $mockImap->shouldReceive('isConfigured')->andReturn(true);
        $mockImap->shouldReceive('getFolderCounts')->andReturn([
            'folders' => $folders,
            'quota' => ['used_kb' => 128, 'limit_kb' => 1048576, 'percent' => 0.1],
        ]);
        $mockImap->shouldReceive('listMessages')->once()->with('inbox', 1, null, '', 'all')->andReturn([
            'folder' => 'inbox',
            'mailbox' => 'INBOX',
            'total' => 1,
            'page' => 1,
            'per_page' => 25,
            'last_page' => 1,
            'messages' => [[
                'uid' => 42,
                'flags' => [],
                'is_seen' => false,
                'is_starred' => false,
                'is_draft' => false,
                'from' => ['name' => 'Rahul Menon', 'email' => 'rahul@example.com', 'display' => 'Rahul Menon <rahul@example.com>'],
                'to' => [['name' => 'PAAMCOS', 'email' => 'contact@paamcos.in', 'display' => 'contact@paamcos.in']],
                'subject' => 'Deposit Inquiry',
                'date_human' => 'Fri, Dec 18, 2026 at 5:00 PM',
                'date_short' => '5:00 PM',
                'timestamp' => 1797593400,
                'size' => 1024,
                'size_human' => '1 KB',
                'has_attachments' => true,
            ]],
        ]);

        $this->app->instance(ImapClientService::class, $mockImap);

        $response = $this->actingAs($superAdmin)->get(route('superadmin.mail.index'));

        $response->assertOk();
        $response->assertViewIs('superadmin.mail.index');
        $response->assertSee('contact@paamcos.in', false);
        $response->assertSee('Deposit Inquiry', false);

        $mockImap->shouldReceive('getMessage')->once()->with('inbox', 42, true)->andReturn([
            'uid' => 42,
            'folder' => 'inbox',
            'mailbox' => 'INBOX',
            'subject' => 'Deposit Inquiry',
            'from' => ['name' => 'Rahul Menon', 'email' => 'rahul@example.com', 'display' => 'Rahul Menon <rahul@example.com>'],
            'to' => [['name' => 'PAAMCOS', 'email' => 'contact@paamcos.in', 'display' => 'contact@paamcos.in']],
            'cc' => [],
            'reply_to' => [],
            'date_human' => 'Fri, Dec 18, 2026 at 5:00 PM',
            'message_id' => '<abc@example.com>',
            'in_reply_to' => '',
            'references' => '',
            'raw_headers' => 'From: rahul@example.com',
            'html' => '<p>Hello team</p>',
            'text' => 'Hello team',
            'snippet' => 'Hello team',
            'attachments' => [],
            'is_seen' => true,
            'is_starred' => false,
            'is_draft' => false,
        ]);

        $showResponse = $this->actingAs($superAdmin)
            ->getJson(route('superadmin.mail.show', ['folder' => 'inbox', 'uid' => 42]));

        $showResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message.uid', 42)
            ->assertJsonPath('message.subject', 'Deposit Inquiry');
    }

    public function test_superadmin_can_send_email_via_separate_superadmin_mailer_and_append_to_sent(): void
    {
        Mail::fake();
        $superAdmin = $this->createUserWithRole('super_admin');

        $mockImap = Mockery::mock(ImapClientService::class)->makePartial();
        $mockImap->shouldReceive('isConfigured')->andReturn(true);
        $mockImap->shouldReceive('appendMessage')
            ->once()
            ->with('sent', Mockery::type('string'), ['\\Seen']);
        $this->app->instance(ImapClientService::class, $mockImap);

        $attachment = UploadedFile::fake()->create('brochure.pdf', 12, 'application/pdf');

        $response = $this->actingAs($superAdmin)->postJson(route('superadmin.mail.send'), [
            'to' => 'customer@example.com',
            'cc' => 'branch@example.com',
            'subject' => 'Welcome to PAAMCOS',
            'body_html' => '<p>Hello from Super Admin inbox</p>',
            'body_text' => 'Hello from Super Admin inbox',
            'attachments' => [$attachment],
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        Mail::mailer('superadmin')->assertSent(SuperAdminComposeMail::class, function (SuperAdminComposeMail $mail): bool {
            return $mail->fromAddress === 'contact@paamcos.in'
                && $mail->subjectText === 'Welcome to PAAMCOS'
                && $mail->hasTo('customer@example.com')
                && $mail->hasCc('branch@example.com')
                && count($mail->attachmentFiles) === 1;
        });
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $superAdmin->id,
            'event' => 'superadmin_mail_sent',
        ]);
    }

    public function test_send_validates_recipient_emails_and_message_body(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        $response = $this->actingAs($superAdmin)->postJson(route('superadmin.mail.send'), [
            'to' => 'not-an-email',
            'subject' => 'Test',
            'body_html' => '',
            'body_text' => '',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);
    }

    public function test_superadmin_can_save_draft_toggle_star_and_run_bulk_actions(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $folders = $this->sampleFolders();

        $mockImap = Mockery::mock(ImapClientService::class)->makePartial();
        $mockImap->shouldReceive('isConfigured')->andReturn(true);
        $mockImap->shouldReceive('getFolderCounts')->andReturn([
            'folders' => $folders,
            'quota' => null,
        ]);
        $mockImap->shouldReceive('appendMessage')
            ->once()
            ->with('drafts', Mockery::type('string'), ['\\Draft', '\\Seen']);
        $mockImap->shouldReceive('setFlag')
            ->once()
            ->with('inbox', [10], '\\Flagged', true);
        $mockImap->shouldReceive('moveMessages')
            ->once()
            ->with('inbox', [10, 11], 'trash');

        $this->app->instance(ImapClientService::class, $mockImap);

        $this->actingAs($superAdmin)->postJson(route('superadmin.mail.draft'), [
            'to' => 'member@example.com',
            'subject' => 'Draft Notice',
            'body_html' => '<p>Draft text</p>',
        ])->assertOk()->assertJsonPath('success', true);

        $this->actingAs($superAdmin)->postJson(route('superadmin.mail.star', ['folder' => 'inbox', 'uid' => 10]), [
            'starred' => true,
        ])->assertOk()->assertJsonPath('starred', true);

        $this->actingAs($superAdmin)->postJson(route('superadmin.mail.bulk-action'), [
            'folder' => 'inbox',
            'action' => 'trash',
            'uids' => [10, 11],
        ])->assertOk()->assertJsonPath('success', true);
    }

    public function test_superadmin_can_download_attachment(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        $mockImap = Mockery::mock(ImapClientService::class)->makePartial();
        $mockImap->shouldReceive('getAttachment')
            ->once()
            ->with('inbox', 5, 0)
            ->andReturn([
                'filename' => 'receipt.txt',
                'mime_type' => 'text/plain',
                'size' => 11,
                'content' => 'hello-world',
            ]);
        $this->app->instance(ImapClientService::class, $mockImap);

        $response = $this->actingAs($superAdmin)->get(route('superadmin.mail.attachment', [
            'folder' => 'inbox',
            'uid' => 5,
            'index' => 0,
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Disposition', 'attachment; filename="receipt.txt"');
        $this->assertSame('hello-world', $response->getContent());
    }

    /**
     * @return array<string, array{key: string, label: string, mailbox: string, messages: int, unseen: int}>
     */
    private function sampleFolders(): array
    {
        return [
            'inbox' => ['key' => 'inbox', 'label' => 'Inbox', 'mailbox' => 'INBOX', 'messages' => 11, 'unseen' => 10],
            'starred' => ['key' => 'starred', 'label' => 'Starred', 'mailbox' => 'INBOX', 'messages' => 1, 'unseen' => 0],
            'sent' => ['key' => 'sent', 'label' => 'Sent', 'mailbox' => 'INBOX.Sent', 'messages' => 0, 'unseen' => 0],
            'drafts' => ['key' => 'drafts', 'label' => 'Drafts', 'mailbox' => 'INBOX.Drafts', 'messages' => 0, 'unseen' => 0],
            'archive' => ['key' => 'archive', 'label' => 'Archive', 'mailbox' => 'INBOX.Archive', 'messages' => 0, 'unseen' => 0],
            'spam' => ['key' => 'spam', 'label' => 'Spam', 'mailbox' => 'INBOX.spam', 'messages' => 0, 'unseen' => 0],
            'trash' => ['key' => 'trash', 'label' => 'Trash', 'mailbox' => 'INBOX.Trash', 'messages' => 0, 'unseen' => 0],
        ];
    }

    private function createUserWithRole(string $roleSlug): User
    {
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => ucfirst(str_replace('_', ' ', $roleSlug)), 'status' => 'active']
        );

        $user = User::factory()->create();
        $user->roles()->attach($role->id);
        $user->load('roles');

        return $user;
    }
}
