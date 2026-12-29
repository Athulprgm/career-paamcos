<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppDistributionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChunkedApkUploadTest extends TestCase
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

    public function test_admin_page_uses_chunked_uploader_and_never_exposes_single_request_file_name(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        $response = $this->actingAs($superAdmin)->get(route('superadmin.app-release.index'));

        $response->assertOk();
        $response->assertSee('id="apkChunkUploadForm"', false);
        $response->assertSee('data-no-loading', false);
        $response->assertSee('data-chunk-size="524288"', false);
        $response->assertSee('data-max-size="268435456"', false);
        $response->assertSee(route('superadmin.app-release.chunks.init'), false);
        $response->assertSee(route('superadmin.app-release.chunks.upload'), false);
        $response->assertSee(route('superadmin.app-release.chunks.complete'), false);
        $response->assertSee('256 MB');
        $response->assertSee('512 KB');
        $response->assertDontSee('name="apk_file"', false);
    }

    public function test_chunk_routes_enforce_web_csrf_and_superadmin_middleware(): void
    {
        $routeNames = [
            'superadmin.app-release.chunks.init',
            'superadmin.app-release.chunks.upload',
            'superadmin.app-release.chunks.complete',
            'superadmin.app-release.chunks.cancel',
        ];

        foreach ($routeNames as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route {$name} must exist.");
            $middleware = $route->gatherMiddleware();
            $this->assertContains('web', $middleware, "Route {$name} must keep web CSRF middleware.");
            $this->assertContains('superadmin', $middleware, "Route {$name} must keep superadmin authorization middleware.");
        }
    }

    public function test_superadmin_can_complete_multi_chunk_apk_upload_stream_download_and_cleanup(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $binary = $this->makeValidApkBinary(payloadBytes: (2 * AppDistributionService::CHUNK_SIZE_BYTES) + 12345);
        $expectedSha256 = hash('sha256', $binary);

        $init = $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'paamco-agent-146mb.apk',
            'total_size' => strlen($binary),
            'apk_version' => '3.4.0',
            'apk_build_number' => '34',
            'min_android_version' => '10.0',
            'apk_release_notes' => 'Chunked upload release with offline sync fixes.',
        ]);

        $init->assertCreated()
            ->assertJsonPath('chunk_size', AppDistributionService::CHUNK_SIZE_BYTES)
            ->assertJsonPath('total_chunks', 3)
            ->assertJsonPath('max_apk_size', AppDistributionService::MAX_APK_SIZE_BYTES);

        $uploadId = (string) $init->json('upload_id');
        $this->assertTrue(Str::isUuid($uploadId));

        $chunks = str_split($binary, AppDistributionService::CHUNK_SIZE_BYTES);
        $this->assertCount(3, $chunks);

        foreach ($chunks as $index => $chunkData) {
            $response = $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
                'upload_id' => $uploadId,
                'chunk_index' => $index,
                'chunk' => UploadedFile::fake()->createWithContent("chunk_{$index}.part", $chunkData),
                'chunk_sha256' => hash('sha256', $chunkData),
            ], ['Accept' => 'application/json']);

            $response->assertOk()
                ->assertJsonPath('upload_id', $uploadId)
                ->assertJsonPath('chunk_index', $index)
                ->assertJsonPath('bytes_written', strlen($chunkData));
        }

        $complete = $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.complete'), [
            'upload_id' => $uploadId,
            'file_sha256' => $expectedSha256,
        ]);

        $complete->assertOk()
            ->assertJsonPath('release.apk_version', '3.4.0')
            ->assertJsonPath('release.apk_build_number', '34')
            ->assertJsonPath('release.apk_sha256', $expectedSha256)
            ->assertJsonPath('redirect_url', route('superadmin.app-release.index'))
            ->assertSessionHas('success');

        $storedPath = (string) Setting::get(AppDistributionService::KEY_APK_PATH);
        $this->assertNotSame('', $storedPath);
        Storage::disk(AppDistributionService::DEFAULT_DISK)->assertExists($storedPath);
        $this->assertSame(
            $expectedSha256,
            hash('sha256', Storage::disk(AppDistributionService::DEFAULT_DISK)->get($storedPath))
        );
        $this->assertSame('3.4.0', Setting::get(AppDistributionService::KEY_APK_VERSION));
        $this->assertSame('34', Setting::get(AppDistributionService::KEY_APK_BUILD_NUMBER));
        $this->assertSame('10.0', Setting::get(AppDistributionService::KEY_MIN_ANDROID_VERSION));
        $this->assertSame('Chunked upload release with offline sync fixes.', Setting::get(AppDistributionService::KEY_APK_RELEASE_NOTES));

        // Temporary chunk directory must be completely deleted after assembly.
        $this->assertFalse(
            Storage::disk(AppDistributionService::DEFAULT_DISK)->exists(AppDistributionService::CHUNK_STORAGE_DIRECTORY.'/'.$uploadId)
        );

        // Audit log entry must be recorded.
        $this->assertTrue(
            AuditLog::where('event', 'app_apk_uploaded')
                ->where('user_id', $superAdmin->id)
                ->get()
                ->contains(fn (AuditLog $log) => ($log->new_values['apk_sha256'] ?? null) === $expectedSha256)
        );

        // Public download page and APK stream must serve the assembled release accurately.
        $this->get(route('app.download'))
            ->assertOk()
            ->assertSee('v3.4.0')
            ->assertSee('Android 10.0+')
            ->assertSee('Chunked upload release with offline sync fixes.');

        $download = $this->get(route('app.download.apk'));
        $download->assertOk();
        $download->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $this->assertSame($binary, $download->streamedContent());
    }

    public function test_retrying_a_chunk_is_idempotent_and_completes_successfully(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $binary = $this->makeValidApkBinary(payloadBytes: AppDistributionService::CHUNK_SIZE_BYTES + 2048);
        $chunks = str_split($binary, AppDistributionService::CHUNK_SIZE_BYTES);

        $uploadId = (string) $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'retry-test.apk',
            'total_size' => strlen($binary),
            'apk_version' => '1.5.0',
        ])->assertCreated()->json('upload_id');

        // Upload chunk 0 twice (simulating an automatic retry).
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
                'upload_id' => $uploadId,
                'chunk_index' => 0,
                'chunk' => UploadedFile::fake()->createWithContent('chunk_0.part', $chunks[0]),
                'chunk_sha256' => hash('sha256', $chunks[0]),
            ], ['Accept' => 'application/json'])->assertOk();
        }

        $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
            'upload_id' => $uploadId,
            'chunk_index' => 1,
            'chunk' => UploadedFile::fake()->createWithContent('chunk_1.part', $chunks[1]),
            'chunk_sha256' => hash('sha256', $chunks[1]),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.complete'), [
            'upload_id' => $uploadId,
            'file_sha256' => hash('sha256', $binary),
        ])->assertOk();

        $this->assertSame(hash('sha256', $binary), Setting::get(AppDistributionService::KEY_APK_SHA256));
    }

    public function test_init_accepts_256mb_limit_and_rejects_oversized_empty_or_invalid_inputs(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        $validMax = $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'max-size.apk',
            'total_size' => AppDistributionService::MAX_APK_SIZE_BYTES,
            'apk_version' => '2.0.0',
        ]);
        $validMax->assertCreated()
            ->assertJsonPath('total_chunks', 512);

        // Clean up the initialized empty session.
        $this->actingAs($superAdmin)
            ->deleteJson(route('superadmin.app-release.chunks.cancel', ['uploadId' => $validMax->json('upload_id')]))
            ->assertOk();

        $tooLarge = $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'too-big.apk',
            'total_size' => AppDistributionService::MAX_APK_SIZE_BYTES + 1,
            'apk_version' => '2.0.0',
        ]);
        $tooLarge->assertUnprocessable()
            ->assertJsonValidationErrors('total_size')
            ->assertJsonPath('message', 'The APK file must not exceed 256 MB.');

        $badExtension = $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'payload.exe',
            'total_size' => 1024,
            'apk_version' => '2.0.0',
        ]);
        $badExtension->assertUnprocessable()->assertJsonValidationErrors('original_filename');

        $emptyFile = $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'empty.apk',
            'total_size' => 0,
            'apk_version' => '2.0.0',
        ]);
        $emptyFile->assertUnprocessable()->assertJsonValidationErrors('total_size');
    }

    public function test_chunk_upload_rejects_oversized_chunk_and_checksum_mismatch(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $binary = $this->makeValidApkBinary(payloadBytes: AppDistributionService::CHUNK_SIZE_BYTES + 1000);
        $firstChunk = substr($binary, 0, AppDistributionService::CHUNK_SIZE_BYTES);

        $uploadId = (string) $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'checksum.apk',
            'total_size' => strlen($binary),
            'apk_version' => '1.0.0',
        ])->assertCreated()->json('upload_id');

        $oversizedChunk = str_repeat('A', AppDistributionService::CHUNK_SIZE_BYTES + 1);
        $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
            'upload_id' => $uploadId,
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('chunk_0.part', $oversizedChunk),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('chunk');

        $wrongHash = str_repeat('0', 64);
        $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
            'upload_id' => $uploadId,
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('chunk_0.part', $firstChunk),
            'chunk_sha256' => $wrongHash,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Chunk 0 failed integrity verification.');
    }

    public function test_invalid_manifest_missing_chunk_and_hash_mismatch_preserve_previous_apk_and_cleanup(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');

        // Publish initial working APK v1.0.0.
        $initialApk = $this->makeValidApkBinary(payloadBytes: 1024);
        $initialSha = hash('sha256', $initialApk);

        $this->actingAs($superAdmin)->post(route('superadmin.app-release.upload-apk'), [
            'apk_file' => UploadedFile::fake()->createWithContent('v1.apk', $initialApk),
            'apk_version' => '1.0.0',
            'apk_release_notes' => 'Stable initial release.',
        ])->assertRedirect(route('superadmin.app-release.index'));

        $previousPath = (string) Setting::get(AppDistributionService::KEY_APK_PATH);

        // 1) Spoofed APK missing AndroidManifest.xml.
        $spoofedBinary = str_repeat('X', 2048);
        $spoofedId = (string) $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'spoofed.apk',
            'total_size' => strlen($spoofedBinary),
            'apk_version' => '2.0.0',
        ])->assertCreated()->json('upload_id');

        $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
            'upload_id' => $spoofedId,
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('chunk_0.part', $spoofedBinary),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.complete'), [
            'upload_id' => $spoofedId,
        ])->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'The uploaded file is not a valid Android APK package (missing ZIP/AndroidManifest.xml structure).'
            );

        $this->assertFalse(
            Storage::disk(AppDistributionService::DEFAULT_DISK)->exists(AppDistributionService::CHUNK_STORAGE_DIRECTORY.'/'.$spoofedId)
        );
        $this->assertPreviousApkIntact($previousPath, '1.0.0', $initialSha, 'Stable initial release.');

        // 2) Missing chunk during completion.
        $twoChunkBinary = $this->makeValidApkBinary(payloadBytes: AppDistributionService::CHUNK_SIZE_BYTES + 1024);
        $missingChunkId = (string) $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'missing.apk',
            'total_size' => strlen($twoChunkBinary),
            'apk_version' => '2.1.0',
        ])->assertCreated()->json('upload_id');

        $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
            'upload_id' => $missingChunkId,
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('chunk_0.part', substr($twoChunkBinary, 0, AppDistributionService::CHUNK_SIZE_BYTES)),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.complete'), [
            'upload_id' => $missingChunkId,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Missing uploaded chunk 1. Please retry the upload.');

        $this->assertFalse(
            Storage::disk(AppDistributionService::DEFAULT_DISK)->exists(AppDistributionService::CHUNK_STORAGE_DIRECTORY.'/'.$missingChunkId)
        );
        $this->assertPreviousApkIntact($previousPath, '1.0.0', $initialSha, 'Stable initial release.');

        // 3) Full-file SHA-256 mismatch during completion.
        $mismatchId = (string) $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'badhash.apk',
            'total_size' => strlen($initialApk),
            'apk_version' => '2.2.0',
        ])->assertCreated()->json('upload_id');

        $this->actingAs($superAdmin)->post(route('superadmin.app-release.chunks.upload'), [
            'upload_id' => $mismatchId,
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('chunk_0.part', $initialApk),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.complete'), [
            'upload_id' => $mismatchId,
            'file_sha256' => str_repeat('f', 64),
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The assembled APK failed SHA-256 integrity verification.');

        $this->assertFalse(
            Storage::disk(AppDistributionService::DEFAULT_DISK)->exists(AppDistributionService::CHUNK_STORAGE_DIRECTORY.'/'.$mismatchId)
        );
        $this->assertPreviousApkIntact($previousPath, '1.0.0', $initialSha, 'Stable initial release.');
    }

    public function test_cancel_deletes_temp_chunks_and_unauthorized_users_cannot_access_sessions(): void
    {
        $owner = $this->createUserWithRole('super_admin');
        $otherSuperAdmin = $this->createUserWithRole('super_admin');
        $agent = $this->createUserWithRole('agent');

        // Unauthenticated requests are redirected to the superadmin login page.
        $this->postJson(route('superadmin.app-release.chunks.init'), [])
            ->assertRedirect(route('superadmin.login'));

        // Non-superadmin role is forbidden.
        $this->actingAs($agent)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'agent.apk',
            'total_size' => 1024,
            'apk_version' => '1.0.0',
        ])->assertForbidden();

        // Owner creates a session.
        $uploadId = (string) $this->actingAs($owner)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'owner.apk',
            'total_size' => 1024,
            'apk_version' => '1.0.0',
        ])->assertCreated()->json('upload_id');

        // Another super admin cannot upload to, complete, or cancel the owner's session.
        $this->actingAs($otherSuperAdmin)->post(route('superadmin.app-release.chunks.upload'), [
            'upload_id' => $uploadId,
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('chunk_0.part', str_repeat('Z', 1024)),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->actingAs($otherSuperAdmin)->postJson(route('superadmin.app-release.chunks.complete'), [
            'upload_id' => $uploadId,
        ])->assertForbidden();

        $this->actingAs($otherSuperAdmin)
            ->deleteJson(route('superadmin.app-release.chunks.cancel', ['uploadId' => $uploadId]))
            ->assertForbidden();

        // Session directory must still exist until the owner cancels it.
        $sessionDir = AppDistributionService::CHUNK_STORAGE_DIRECTORY.'/'.$uploadId;
        $this->assertTrue(Storage::disk(AppDistributionService::DEFAULT_DISK)->exists($sessionDir));

        $this->actingAs($owner)
            ->deleteJson(route('superadmin.app-release.chunks.cancel', ['uploadId' => $uploadId]))
            ->assertOk()
            ->assertJsonPath('cancelled', true);

        $this->assertFalse(Storage::disk(AppDistributionService::DEFAULT_DISK)->exists($sessionDir));
    }

    public function test_expired_chunk_sessions_are_cleaned_up_on_new_init(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $staleId = Str::uuid()->toString();
        $staleDir = AppDistributionService::CHUNK_STORAGE_DIRECTORY.'/'.$staleId;

        Storage::disk(AppDistributionService::DEFAULT_DISK)->put(
            $staleDir.'/meta.json',
            json_encode([
                'upload_id' => $staleId,
                'user_id' => $superAdmin->id,
                'expires_at' => now()->subHour()->timestamp,
            ], JSON_THROW_ON_ERROR)
        );
        Storage::disk(AppDistributionService::DEFAULT_DISK)->put($staleDir.'/chunk_000000.part', 'stale');

        $newId = (string) $this->actingAs($superAdmin)->postJson(route('superadmin.app-release.chunks.init'), [
            'original_filename' => 'fresh.apk',
            'total_size' => 2048,
            'apk_version' => '1.1.0',
        ])->assertCreated()->json('upload_id');

        $this->assertFalse(Storage::disk(AppDistributionService::DEFAULT_DISK)->exists($staleDir));
        $this->assertTrue(
            Storage::disk(AppDistributionService::DEFAULT_DISK)->exists(AppDistributionService::CHUNK_STORAGE_DIRECTORY.'/'.$newId)
        );
    }

    private function assertPreviousApkIntact(string $expectedPath, string $expectedVersion, string $expectedSha256, string $expectedNotes): void
    {
        Setting::clearRuntimeCache();
        Storage::disk(AppDistributionService::DEFAULT_DISK)->assertExists($expectedPath);
        $this->assertSame($expectedPath, Setting::get(AppDistributionService::KEY_APK_PATH));
        $this->assertSame($expectedVersion, Setting::get(AppDistributionService::KEY_APK_VERSION));
        $this->assertSame($expectedSha256, Setting::get(AppDistributionService::KEY_APK_SHA256));
        $this->assertSame($expectedNotes, Setting::get(AppDistributionService::KEY_APK_RELEASE_NOTES));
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
     * Build a minimal valid ZIP/APK binary containing AndroidManifest.xml with deterministic padding.
     */
    private function makeValidApkBinary(int $payloadBytes = 0): string
    {
        $manifestName = 'AndroidManifest.xml';
        $manifestBody = '<manifest package="in.paamcos.agent"/>';
        $nameLen = strlen($manifestName);
        $bodyLen = strlen($manifestBody);

        $binary = "PK\x03\x04"
            .pack('vvvvvVVVvv', 20, 0, 0, 0, 0, crc32($manifestBody), $bodyLen, $bodyLen, $nameLen, 0)
            .$manifestName
            .$manifestBody;

        if ($payloadBytes > 0) {
            $binary .= str_repeat('P', $payloadBytes);
        }

        return $binary;
    }
}
