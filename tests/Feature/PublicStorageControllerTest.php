<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicStorageControllerTest extends TestCase
{
    public function test_serves_agent_profile_image_from_public_disk(): void
    {
        Storage::fake('public');
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('agents/avatar-sample.png', $pngBytes);

        $response = $this->get('/storage/agents/avatar-sample.png');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($pngBytes, $response->streamedContent());
    }

    public function test_returns_not_found_when_public_storage_file_is_missing(): void
    {
        Storage::fake('public');

        $response = $this->get('/storage/agents/missing-avatar.jpg');

        $response->assertNotFound();
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function unsafeStoragePaths(): array
    {
        return [
            'dotfile root' => ['.gitignore', true],
            'dotfile nested' => ['agents/.htaccess', true],
            'php script' => ['agents/shell.php', true],
            'svg with potential script' => ['agents/vector.svg', true],
            'html file' => ['agents/page.html', true],
            'traversal sequence' => ['agents/../../.env', false],
            'encoded traversal' => ['agents/%2e%2e/%2e%2e/.env', false],
            'encoded backslash traversal' => ['agents%5C..%5C..%5C.env', false],
        ];
    }

    #[DataProvider('unsafeStoragePaths')]
    public function test_rejects_traversal_hidden_and_executable_paths(string $unsafePath, bool $createOnFakeDisk): void
    {
        Storage::fake('public');
        if ($createOnFakeDisk) {
            Storage::disk('public')->put($unsafePath, 'unsafe-content');
        }

        $response = $this->get('/storage/'.$unsafePath);

        $response->assertNotFound();
    }

    public function test_does_not_serve_files_stored_on_private_local_disk(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('local')->put('kyc_documents/private-doc.png', 'secret-kyc-bytes');

        $response = $this->get('/storage/kyc_documents/private-doc.png');

        $response->assertNotFound();
    }

    public function test_agent_and_user_profile_image_url_normalizes_leading_storage_prefix(): void
    {
        $agent = new Agent(['profile_image' => 'storage/agents/sample.jpg']);
        $user = new User(['profile_image' => '/storage/profiles/sample.png']);

        $this->assertSame(asset('storage/agents/sample.jpg'), $agent->profile_image_url);
        $this->assertSame(asset('storage/profiles/sample.png'), $user->profile_image_url);
    }
}
