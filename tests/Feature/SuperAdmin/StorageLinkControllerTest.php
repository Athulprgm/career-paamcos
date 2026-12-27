<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Role;
use App\Models\User;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class StorageLinkControllerTest extends TestCase
{
    use DatabaseTransactions;

    private string $tempBaseDir;

    private string $tempLinkPath;

    private string $tempTargetPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempBaseDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'multicred_storage_link_test_'.uniqid('', true);
        $this->tempLinkPath = $this->tempBaseDir.DIRECTORY_SEPARATOR.'public_storage';
        $this->tempTargetPath = $this->tempBaseDir.DIRECTORY_SEPARATOR.'app_public';

        File::ensureDirectoryExists($this->tempTargetPath);
        config()->set('filesystems.links', [
            $this->tempLinkPath => $this->tempTargetPath,
        ]);
    }

    protected function tearDown(): void
    {
        if (is_link($this->tempLinkPath)) {
            @unlink($this->tempLinkPath);
        } elseif (windows_os() && is_dir($this->tempLinkPath)) {
            $parentReal = realpath(dirname($this->tempLinkPath));
            $resolved = realpath($this->tempLinkPath);
            if ($parentReal !== false && $resolved !== false && strtolower($resolved) !== strtolower($parentReal.DIRECTORY_SEPARATOR.basename($this->tempLinkPath))) {
                @rmdir($this->tempLinkPath);
            }
        }

        if (is_dir($this->tempBaseDir)) {
            File::deleteDirectory($this->tempBaseDir);
        }

        parent::tearDown();
    }

    public function test_guest_is_redirected_to_superadmin_login_when_accessing_storage_link(): void
    {
        $response = $this->get(route('superadmin.storage-link'));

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
    public function test_non_superadmin_user_cannot_access_storage_link(string $roleSlug): void
    {
        $user = $this->createUserWithRole($roleSlug);

        $response = $this->actingAs($user)->get(route('superadmin.storage-link'));

        $response->assertForbidden();
    }

    public function test_superadmin_can_create_storage_link_and_record_audit_log(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        File::put($this->tempTargetPath.DIRECTORY_SEPARATOR.'probe.txt', 'ok');

        // BUG-0051: GET is strictly read-only
        $getResponse = $this->actingAs($superAdmin)->get(route('superadmin.storage-link'));
        $getResponse->assertOk();
        $getResponse->assertViewIs('superadmin.storage-link');
        $getResponse->assertSee('Action Needed', false);
        $this->assertDatabaseMissing('audit_logs', [
            'user_id' => $superAdmin->id,
            'event' => 'storage_link_checked',
        ]);

        // POST applies the link and writes the audit log
        $response = $this->actingAs($superAdmin)->post(route('superadmin.storage-link.apply'));
        $response->assertOk();
        $response->assertViewIs('superadmin.storage-link');
        $response->assertSee('Linked', false);
        $this->assertTrue(file_exists($this->tempLinkPath.DIRECTORY_SEPARATOR.'probe.txt'));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $superAdmin->id,
            'event' => 'storage_link_checked',
        ]);
    }

    public function test_superadmin_receives_json_already_linked_status_when_link_already_exists(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $this->actingAs($superAdmin)->postJson(route('superadmin.storage-link.apply'))
            ->assertOk()
            ->assertJsonPath('results.0.status', 'linked');

        $secondResponse = $this->actingAs($superAdmin)->getJson(route('superadmin.storage-link'));

        $secondResponse->assertOk();
        $secondResponse->assertJsonPath('success', true);
        $secondResponse->assertJsonPath('results.0.status', 'already_linked');
    }

    public function test_superadmin_replaces_empty_directory_with_storage_link(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        File::ensureDirectoryExists($this->tempLinkPath);
        File::put($this->tempLinkPath.DIRECTORY_SEPARATOR.'.gitignore', "*\n!.gitignore\n");

        $getResponse = $this->actingAs($superAdmin)->getJson(route('superadmin.storage-link'));
        $getResponse->assertOk();
        $getResponse->assertJsonPath('results.0.status', 'empty_directory');

        $response = $this->actingAs($superAdmin)->postJson(route('superadmin.storage-link.apply'));

        $response->assertOk();
        $response->assertJsonPath('results.0.status', 'linked');
    }

    public function test_superadmin_preserves_non_empty_directory_until_explicit_post_replacement(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        File::ensureDirectoryExists($this->tempLinkPath.DIRECTORY_SEPARATOR.'agents');
        File::put($this->tempLinkPath.DIRECTORY_SEPARATOR.'agents'.DIRECTORY_SEPARATOR.'legacy.jpg', 'legacy-bytes');

        $getResponse = $this->actingAs($superAdmin)->getJson(route('superadmin.storage-link'));

        $getResponse->assertOk();
        $getResponse->assertJsonPath('results.0.status', 'directory_exists');
        $this->assertFileExists($this->tempLinkPath.DIRECTORY_SEPARATOR.'agents'.DIRECTORY_SEPARATOR.'legacy.jpg');

        $postResponse = $this->actingAs($superAdmin)->postJson(route('superadmin.storage-link'), [
            'replace_directory' => '1',
        ]);

        $postResponse->assertOk();
        $postResponse->assertJsonPath('results.0.status', 'linked');
        $this->assertFileExists($this->tempTargetPath.DIRECTORY_SEPARATOR.'agents'.DIRECTORY_SEPARATOR.'legacy.jpg');
        $this->assertSame('legacy-bytes', file_get_contents($this->tempLinkPath.DIRECTORY_SEPARATOR.'agents'.DIRECTORY_SEPARATOR.'legacy.jpg'));
    }

    public function test_superadmin_reports_fallback_active_when_symlink_creation_fails(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $mockFiles = Mockery::mock(Filesystem::class);
        $mockFiles->shouldReceive('link')
            ->once()
            ->with($this->tempTargetPath, $this->tempLinkPath)
            ->andThrow(new RuntimeException('symlink() has been disabled for security reasons'));
        $this->app->instance('files', $mockFiles);

        $response = $this->actingAs($superAdmin)->postJson(route('superadmin.storage-link.apply'));

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('results.0.status', 'fallback_active');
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
