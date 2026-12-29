<?php

namespace Tests\Feature;

use App\Mail\AccountWelcomeMail;
use App\Mail\AgentLoginLinkMail;
use App\Models\Agent;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppDistributionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppDownloadFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::clearRuntimeCache();
        Storage::fake(AppDistributionService::DEFAULT_DISK);
    }

    protected function tearDown(): void
    {
        Setting::clearRuntimeCache();

        parent::tearDown();
    }

    public function test_guest_can_view_official_download_page_with_apk_play_store_and_qr(): void
    {
        Setting::set('society.name', 'Pristine Agro & <script> Society', 'string', 'society');
        Setting::set('society.short_name', 'PAAMCO', 'string', 'society');
        Setting::set(AppDistributionService::KEY_PLAY_STORE_PUBLISHED, false, 'boolean', AppDistributionService::GROUP);

        $response = $this->get(route('app.download'));

        $response->assertOk();
        $response->assertViewIs('download.index');
        $response->assertSee('Official Download Page');
        $response->assertSee('Download APK');
        $response->assertSee('Google Play');
        $response->assertSee('Coming Soon');
        $response->assertSee(route('app.download.google-play'), false);
        $response->assertSee(route('app.download.qr', ['size' => 240]), false);
        $response->assertSee('Pristine Agro &amp; &lt;script&gt; Society', false);
        $response->assertDontSee('<script> Society', false);
    }

    public function test_qr_code_endpoint_returns_crisp_svg_and_supports_download(): void
    {
        $inlineResponse = $this->get(route('app.download.qr'));

        $inlineResponse->assertOk();
        $inlineResponse->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $inlineResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('<svg', $inlineResponse->getContent());

        $downloadResponse = $this->get(route('app.download.qr', ['download' => 1, 'size' => 512]));

        $downloadResponse->assertOk();
        $this->assertStringContainsString('attachment;', (string) $downloadResponse->headers->get('Content-Disposition'));
    }

    public function test_downloading_apk_when_none_uploaded_redirects_back_with_notice(): void
    {
        Setting::set(AppDistributionService::KEY_APK_PATH, null, 'string', AppDistributionService::GROUP);

        $response = $this->get(route('app.download.apk'));

        $response->assertRedirect(route('app.download'));
        $response->assertSessionHas('status');
    }

    public function test_google_play_unpublished_shows_coming_soon_with_apk_fallback(): void
    {
        Setting::set(AppDistributionService::KEY_PLAY_STORE_PUBLISHED, false, 'boolean', AppDistributionService::GROUP);
        Setting::set(AppDistributionService::KEY_PLAY_STORE_URL, null, 'string', AppDistributionService::GROUP);

        $superAdmin = $this->createUserWithRole('super_admin');
        $this->actingAs($superAdmin)->post(route('superadmin.app-release.upload-apk'), [
            'apk_file' => $this->makeFakeApkFile('agent-v1.apk'),
            'apk_version' => '1.2.0',
            'apk_build_number' => '12',
        ])->assertRedirect(route('superadmin.app-release.index'));

        $response = $this->get(route('app.download.google-play'));

        $response->assertOk();
        $response->assertViewIs('download.coming-soon');
        $response->assertSee('Coming Soon to Google Play');
        $response->assertSee('Download APK (v1.2.0)');
        $response->assertSee('href="'.route('app.download.apk').'"', false);
    }

    public function test_google_play_published_redirects_to_verified_play_store_url(): void
    {
        $playUrl = 'https://play.google.com/store/apps/details?id=in.paamcos.agent';
        Setting::set(AppDistributionService::KEY_PLAY_STORE_PUBLISHED, true, 'boolean', AppDistributionService::GROUP);
        Setting::set(AppDistributionService::KEY_PLAY_STORE_URL, $playUrl, 'string', AppDistributionService::GROUP);

        $response = $this->get(route('app.download.google-play'));

        $response->assertRedirect($playUrl);
    }

    public function test_superadmin_can_upload_stream_and_remove_latest_apk(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        $uploadResponse = $this->actingAs($superAdmin)->post(route('superadmin.app-release.upload-apk'), [
            'apk_file' => $this->makeFakeApkFile('paamco-agent-release.apk'),
            'apk_version' => '2.1.0',
            'apk_build_number' => '21',
            'min_android_version' => '9.0',
            'apk_release_notes' => 'Added faster offline Pigmi receipt sync.',
        ]);

        $uploadResponse->assertRedirect(route('superadmin.app-release.index'));
        $uploadResponse->assertSessionHas('success');

        $storedPath = (string) Setting::get(AppDistributionService::KEY_APK_PATH);
        $this->assertNotSame('', $storedPath);
        Storage::disk(AppDistributionService::DEFAULT_DISK)->assertExists($storedPath);

        $pageResponse = $this->get(route('app.download'));
        $pageResponse->assertOk();
        $pageResponse->assertSee('v2.1.0');
        $pageResponse->assertSee('Android 9.0+');
        $pageResponse->assertSee('Added faster offline Pigmi receipt sync.');

        $downloadResponse = $this->get(route('app.download.apk'));
        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $downloadResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('paamco-agent-v2.1.0.apk', (string) $downloadResponse->headers->get('Content-Disposition'));

        $deleteResponse = $this->actingAs($superAdmin)->delete(route('superadmin.app-release.apk.destroy'));
        $deleteResponse->assertRedirect(route('superadmin.app-release.index'));
        Storage::disk(AppDistributionService::DEFAULT_DISK)->assertMissing($storedPath);
        $this->assertNull(Setting::get(AppDistributionService::KEY_APK_PATH));
    }

    public function test_upload_rejects_non_apk_extension_and_invalid_binary_payload(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        $badExtResponse = $this->actingAs($superAdmin)->post(route('superadmin.app-release.upload-apk'), [
            'apk_file' => UploadedFile::fake()->create('malicious.php', 10, 'application/x-php'),
            'apk_version' => '1.0.0',
        ]);
        $badExtResponse->assertSessionHasErrors('apk_file');

        $fakeApkResponse = $this->actingAs($superAdmin)->post(route('superadmin.app-release.upload-apk'), [
            'apk_file' => UploadedFile::fake()->createWithContent('spoofed.apk', '<?php echo "nope"; ?>'),
            'apk_version' => '1.0.0',
        ]);
        $fakeApkResponse->assertSessionHasErrors('apk_file');
    }

    public function test_play_store_settings_validation_prevents_missing_or_untrusted_redirect_urls(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        $missingUrl = $this->actingAs($superAdmin)->put(route('superadmin.app-release.settings.update'), [
            'play_store_published' => '1',
            'play_store_url' => '',
        ]);
        $missingUrl->assertSessionHasErrors('play_store_url');

        $untrustedHost = $this->actingAs($superAdmin)->put(route('superadmin.app-release.settings.update'), [
            'play_store_published' => '1',
            'play_store_url' => 'https://evil.example.com/fake-app',
        ]);
        $untrustedHost->assertSessionHasErrors('play_store_url');

        $valid = $this->actingAs($superAdmin)->put(route('superadmin.app-release.settings.update'), [
            'play_store_published' => '1',
            'play_store_url' => 'https://play.google.com/store/apps/details?id=in.paamcos.agent',
            'min_android_version' => '8.0',
        ]);
        $valid->assertRedirect(route('superadmin.app-release.index'));
        $this->assertTrue((bool) Setting::get(AppDistributionService::KEY_PLAY_STORE_PUBLISHED));
    }

    public function test_only_superadmin_can_access_app_release_management(): void
    {
        $this->get(route('superadmin.app-release.index'))
            ->assertRedirect(route('superadmin.login'));

        $agentUser = $this->createUserWithRole('agent');

        $this->actingAs($agentUser)
            ->get(route('superadmin.app-release.index'))
            ->assertForbidden();

        $superAdmin = $this->createUserWithRole('super_admin');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.app-release.index'))
            ->assertOk()
            ->assertSee('Mobile App &amp; APK Release', false)
            ->assertSee('Official Download QR Code');
    }

    public function test_agent_emails_and_login_page_link_to_official_download_flow(): void
    {
        $welcomeMail = new AccountWelcomeMail(
            recipientName: 'Rahul Menon',
            accountType: 'Agent',
            loginEmail: 'rahul.menon@example.com',
            rawPassword: 'TempPass#123',
            loginUrl: route('agent.login'),
            identifier: 'AGT 2026 00147',
            roleOrRank: 'Associate'
        );

        $welcomeHtml = $welcomeMail->render();
        $this->assertStringContainsString(route('app.download'), $welcomeHtml);
        $this->assertStringContainsString(route('app.download.google-play'), $welcomeHtml);

        $agent = new Agent([
            'name' => 'Rahul Menon',
            'email' => 'rahul.menon@example.com',
            'agent_id' => 'AGT202600147',
            'member_code' => 'AGT202600147',
        ]);

        $loginLinkMail = new AgentLoginLinkMail($agent, route('agent.login'));
        $loginLinkHtml = $loginLinkMail->render();
        $this->assertStringContainsString(route('app.download'), $loginLinkHtml);
        $this->assertStringContainsString(route('app.download.google-play'), $loginLinkHtml);

        $this->get(route('agent.login'))
            ->assertOk()
            ->assertSee('href="'.route('app.download').'"', false)
            ->assertSee('Download App');
    }

    private function createUserWithRole(string $slug): User
    {
        $role = Role::firstOrCreate(['slug' => $slug], [
            'name' => ucwords(str_replace('_', ' ', $slug)),
            'status' => 'active',
        ]);

        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * Build a minimal valid ZIP/APK local file header containing AndroidManifest.xml.
     */
    private function makeFakeApkFile(string $filename): UploadedFile
    {
        $manifestName = 'AndroidManifest.xml';
        $manifestBody = '<manifest package="in.paamcos.agent"/>';
        $nameLen = strlen($manifestName);
        $bodyLen = strlen($manifestBody);

        // Minimal ZIP local file header (30 bytes) + filename + payload.
        $binary = "PK\x03\x04"
            .pack('vvvvvVVVvv', 20, 0, 0, 0, 0, crc32($manifestBody), $bodyLen, $bodyLen, $nameLen, 0)
            .$manifestName
            .$manifestBody;

        return UploadedFile::fake()->createWithContent($filename, $binary);
    }
}
