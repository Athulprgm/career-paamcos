<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AppDistributionService;
use App\Services\SimpleQrGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class AppReleaseController extends Controller
{
    public function __construct(
        public AppDistributionService $appDistribution,
        public SimpleQrGenerator $qrGenerator
    ) {}

    /**
     * Show the Mobile App Distribution, APK Upload & Google Play Status management page.
     */
    public function index(): View
    {
        $release = $this->appDistribution->getStatus();

        return view('superadmin.app-release.index', [
            'release' => $release,
            'qrDataUri' => $this->qrGenerator->toSvgDataUri($release['download_page_url'], 260, 3),
            'phpUploadMax' => ini_get('upload_max_filesize') ?: 'unknown',
            'phpPostMax' => ini_get('post_max_size') ?: 'unknown',
            'chunkSizeBytes' => AppDistributionService::CHUNK_SIZE_BYTES,
            'maxApkSizeBytes' => AppDistributionService::MAX_APK_SIZE_BYTES,
            'maxApkSizeMb' => (int) (AppDistributionService::MAX_APK_SIZE_BYTES / (1024 * 1024)),
            'chunkSizeKb' => AppDistributionService::CHUNK_SIZE_KB,
        ]);
    }

    /**
     * Upload and publish a new latest Android APK release (legacy single-request fallback).
     */
    public function uploadApk(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'apk_file' => ['required', 'file', 'extensions:apk', 'max:'.AppDistributionService::MAX_APK_SIZE_KB],
            'apk_version' => ['required', 'string', 'max:40', 'regex:/^v?\d+(\.\d+){0,3}([+-][A-Za-z0-9.-]+)?$/'],
            'apk_build_number' => ['nullable', 'string', 'max:30'],
            'min_android_version' => ['nullable', 'string', 'max:20'],
            'apk_release_notes' => ['nullable', 'string', 'max:1500'],
        ], [
            'apk_file.extensions' => 'Only Android APK (.apk) files are accepted.',
            'apk_file.max' => 'The APK file must not exceed 256 MB.',
            'apk_version.regex' => 'Enter a valid version number such as 1.0.0 or 1.2.3.',
        ]);

        $validator->after(function ($validator) use ($request): void {
            if ($validator->errors()->has('apk_file') || ! $request->hasFile('apk_file')) {
                return;
            }

            $uploadedFile = $request->file('apk_file');
            $realPath = $uploadedFile?->getRealPath();

            if (! is_string($realPath) || ! $this->appDistribution->isValidApkFile($realPath)) {
                $validator->errors()->add(
                    'apk_file',
                    'The uploaded file is not a valid Android APK package (missing ZIP/AndroidManifest.xml structure).'
                );
            }
        });

        $validated = $validator->validate();
        $previous = $this->appDistribution->getStatus();

        $updated = $this->appDistribution->storeApk(
            file: $request->file('apk_file'),
            version: $validated['apk_version'],
            buildNumber: $validated['apk_build_number'] ?? null,
            releaseNotes: $validated['apk_release_notes'] ?? null,
            minAndroidVersion: $validated['min_android_version'] ?? null
        );

        $this->recordApkUploadedAudit($previous, $updated);

        return redirect()
            ->route('superadmin.app-release.index')
            ->with('success', "Android APK v{$updated['apk_version']} uploaded and is now live on the Official Download Page.");
    }

    /**
     * Initialize a chunked APK upload session so large APKs never hit Nginx single-request limits.
     */
    public function initChunkUpload(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'original_filename' => ['required', 'string', 'max:255', 'regex:/\.apk$/i'],
            'total_size' => ['required', 'integer', 'min:1', 'max:'.AppDistributionService::MAX_APK_SIZE_BYTES],
            'apk_version' => ['required', 'string', 'max:40', 'regex:/^v?\d+(\.\d+){0,3}([+-][A-Za-z0-9.-]+)?$/'],
            'apk_build_number' => ['nullable', 'string', 'max:30'],
            'min_android_version' => ['nullable', 'string', 'max:20'],
            'apk_release_notes' => ['nullable', 'string', 'max:1500'],
        ], [
            'original_filename.regex' => 'Only Android APK (.apk) files are accepted.',
            'total_size.min' => 'The selected APK file is empty.',
            'total_size.max' => 'The APK file must not exceed 256 MB.',
            'apk_version.regex' => 'Enter a valid version number such as 1.0.0 or 1.2.3.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        try {
            $session = $this->appDistribution->initializeChunkUpload(
                userId: (int) $request->user()->id,
                originalFilename: (string) $validated['original_filename'],
                totalSize: (int) $validated['total_size'],
                version: (string) $validated['apk_version'],
                buildNumber: $validated['apk_build_number'] ?? null,
                releaseNotes: $validated['apk_release_notes'] ?? null,
                minAndroidVersion: $validated['min_android_version'] ?? null
            );
        } catch (\Throwable $e) {
            return $this->chunkErrorResponse($e);
        }

        return response()->json($session, 201);
    }

    /**
     * Receive and persist a single 512 KB chunk for an active APK upload session.
     */
    public function uploadChunk(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'upload_id' => ['required', 'uuid'],
            'chunk_index' => ['required', 'integer', 'min:0', 'max:'.(AppDistributionService::MAX_UPLOAD_CHUNKS - 1)],
            'chunk' => ['required', 'file', 'max:'.AppDistributionService::CHUNK_SIZE_KB],
            'chunk_sha256' => ['nullable', 'string', 'size:64', 'regex:/^[a-fA-F0-9]{64}$/'],
        ], [
            'chunk.max' => 'Each upload chunk must not exceed 512 KB.',
            'chunk_sha256.regex' => 'Invalid chunk checksum format.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        try {
            $result = $this->appDistribution->storeChunk(
                uploadId: (string) $validated['upload_id'],
                userId: (int) $request->user()->id,
                chunkIndex: (int) $validated['chunk_index'],
                chunkFile: $request->file('chunk'),
                expectedSha256: $validated['chunk_sha256'] ?? null
            );
        } catch (\Throwable $e) {
            return $this->chunkErrorResponse($e);
        }

        return response()->json($result);
    }

    /**
     * Assemble all uploaded chunks via streaming, verify APK integrity & AndroidManifest.xml, and publish.
     */
    public function completeChunkUpload(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'upload_id' => ['required', 'uuid'],
            'file_sha256' => ['nullable', 'string', 'size:64', 'regex:/^[a-fA-F0-9]{64}$/'],
        ], [
            'file_sha256.regex' => 'Invalid file checksum format.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $previous = $this->appDistribution->getStatus();

        try {
            $updated = $this->appDistribution->finalizeChunkUpload(
                uploadId: (string) $validated['upload_id'],
                userId: (int) $request->user()->id,
                expectedFileSha256: $validated['file_sha256'] ?? null
            );
        } catch (\Throwable $e) {
            return $this->chunkErrorResponse($e);
        }

        $this->recordApkUploadedAudit($previous, $updated);

        $message = "Android APK v{$updated['apk_version']} uploaded and is now live on the Official Download Page.";
        $request->session()->flash('success', $message);

        return response()->json([
            'message' => $message,
            'release' => [
                'apk_version' => $updated['apk_version'],
                'apk_build_number' => $updated['apk_build_number'],
                'apk_formatted_size' => $updated['apk_formatted_size'],
                'apk_file_name' => $updated['apk_file_name'],
                'apk_sha256' => $updated['apk_sha256'],
                'apk_download_url' => $updated['apk_download_url'],
            ],
            'redirect_url' => route('superadmin.app-release.index'),
        ]);
    }

    /**
     * Cancel an in-progress chunked upload and remove its temporary chunk directory.
     */
    public function cancelChunkUpload(Request $request, string $uploadId): JsonResponse
    {
        try {
            $deleted = $this->appDistribution->cancelChunkUpload(
                uploadId: $uploadId,
                userId: (int) $request->user()->id
            );
        } catch (\Throwable $e) {
            return $this->chunkErrorResponse($e);
        }

        return response()->json([
            'cancelled' => $deleted,
            'message' => $deleted ? 'Upload cancelled and temporary chunks removed.' : 'No active upload chunks found.',
        ]);
    }

    /**
     * Update Google Play publication status (Unpublished / Published) and store listing URL.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $published = $request->boolean('play_store_published');

        $validator = Validator::make($request->all(), [
            'play_store_published' => ['nullable', 'boolean'],
            'play_store_url' => ['nullable', 'url:https', 'max:500'],
            'min_android_version' => ['nullable', 'string', 'max:20'],
        ], [
            'play_store_url.url' => 'The Google Play URL must be a valid HTTPS link.',
        ]);

        $validator->after(function ($validator) use ($request, $published): void {
            $url = trim((string) $request->input('play_store_url', ''));

            if ($published && $url === '') {
                $validator->errors()->add(
                    'play_store_url',
                    'A verified Google Play Store URL is required when marking the app as Published.'
                );

                return;
            }

            if ($url !== '' && ! $this->appDistribution->isValidPlayStoreUrl($url)) {
                $validator->errors()->add(
                    'play_store_url',
                    'The Google Play URL must use HTTPS and point to play.google.com.'
                );
            }
        });

        $validated = $validator->validate();
        $previous = $this->appDistribution->getStatus();

        $this->appDistribution->updateStoreSettings(
            published: $published,
            playStoreUrl: $validated['play_store_url'] ?? null,
            minAndroidVersion: $validated['min_android_version'] ?? null
        );

        $updated = $this->appDistribution->getStatus();

        AuditLog::record(
            event: 'app_store_settings_updated',
            description: 'Super Admin ['.auth()->user()->name.'] set Google Play status to '.($updated['is_play_store_live'] ? 'Published' : 'Unpublished (Coming Soon)').'.',
            oldValues: [
                'play_store_published' => $previous['play_store_published'],
                'play_store_url' => $previous['play_store_url'],
            ],
            newValues: [
                'play_store_published' => $updated['play_store_published'],
                'play_store_url' => $updated['play_store_url'],
            ]
        );

        return redirect()
            ->route('superadmin.app-release.index')
            ->with(
                'success',
                $updated['is_play_store_live']
                    ? 'Google Play status updated to Published. Users will now be redirected to the Play Store.'
                    : 'Google Play status set to Unpublished. Users clicking Google Play will see the Coming Soon page with APK download.'
            );
    }

    /**
     * Remove the currently uploaded APK package.
     */
    public function destroyApk(): RedirectResponse
    {
        $previous = $this->appDistribution->getStatus();
        $this->appDistribution->deleteApk();

        AuditLog::record(
            event: 'app_apk_removed',
            description: 'Super Admin ['.auth()->user()->name.'] removed the uploaded Android APK release.',
            oldValues: [
                'apk_version' => $previous['apk_version'],
                'apk_file_name' => $previous['apk_file_name'],
            ],
            newValues: ['apk_version' => null]
        );

        return redirect()
            ->route('superadmin.app-release.index')
            ->with('success', 'The uploaded APK release has been removed.');
    }

    /**
     * Record the APK upload audit log entry with previous and new release metadata.
     *
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $updated
     */
    private function recordApkUploadedAudit(array $previous, array $updated): void
    {
        AuditLog::record(
            event: 'app_apk_uploaded',
            description: 'Super Admin ['.auth()->user()->name."] uploaded Android APK v{$updated['apk_version']} ({$updated['apk_formatted_size']}).",
            oldValues: [
                'apk_version' => $previous['apk_version'],
                'apk_file_name' => $previous['apk_file_name'],
                'apk_sha256' => $previous['apk_sha256'],
            ],
            newValues: [
                'apk_version' => $updated['apk_version'],
                'apk_file_name' => $updated['apk_file_name'],
                'apk_sha256' => $updated['apk_sha256'],
            ]
        );
    }

    /**
     * Convert service exceptions into clean JSON responses with appropriate HTTP status codes.
     */
    private function chunkErrorResponse(\Throwable $e): JsonResponse
    {
        $code = (int) $e->getCode();
        $status = in_array($code, [403, 404, 410, 422], true) ? $code : 500;
        if ($status === 500) {
            report($e);
        }
        $message = $status === 500
            ? 'An unexpected server error occurred while processing the APK upload. Please try again.'
            : $e->getMessage();

        return response()->json([
            'message' => $message,
        ], $status);
    }
}
