<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class AppDistributionService
{
    public const GROUP = 'app_release';

    public const DEFAULT_DISK = 'local';

    public const STORAGE_DIRECTORY = 'app-releases';

    public const CHUNK_STORAGE_DIRECTORY = 'app-releases/chunks';

    public const CHUNK_SIZE_BYTES = 524288; // 512 KB

    public const CHUNK_SIZE_KB = 512;

    public const MAX_APK_SIZE_BYTES = 268435456; // 256 MB

    public const MAX_APK_SIZE_KB = 262144; // 256 MB

    public const CHUNK_SESSION_TTL_SECONDS = 86400; // 24 hours

    public const MAX_UPLOAD_CHUNKS = 512; // 256 MB / 512 KB

    public const KEY_APK_DISK = 'app_release.apk_disk';

    public const KEY_APK_PATH = 'app_release.apk_path';

    public const KEY_APK_ORIGINAL_NAME = 'app_release.apk_original_name';

    public const KEY_APK_VERSION = 'app_release.apk_version';

    public const KEY_APK_BUILD_NUMBER = 'app_release.apk_build_number';

    public const KEY_APK_FILE_SIZE = 'app_release.apk_file_size';

    public const KEY_APK_SHA256 = 'app_release.apk_sha256';

    public const KEY_APK_RELEASE_NOTES = 'app_release.apk_release_notes';

    public const KEY_APK_UPDATED_AT = 'app_release.apk_updated_at';

    public const KEY_PLAY_STORE_PUBLISHED = 'app_release.play_store_published';

    public const KEY_PLAY_STORE_URL = 'app_release.play_store_url';

    public const KEY_MIN_ANDROID_VERSION = 'app_release.min_android_version';

    /**
     * Allowed hostnames for Google Play redirects (prevents open redirects).
     *
     * @var array<int, string>
     */
    private const ALLOWED_PLAY_HOSTS = [
        'play.google.com',
        'www.play.google.com',
    ];

    /**
     * Retrieve normalized app distribution status and metadata.
     *
     * @return array{
     *     has_apk: bool,
     *     apk_disk: string,
     *     apk_path: ?string,
     *     apk_file_name: ?string,
     *     apk_version: ?string,
     *     apk_build_number: ?string,
     *     apk_file_size: int,
     *     apk_formatted_size: ?string,
     *     apk_sha256: ?string,
     *     apk_release_notes: ?string,
     *     apk_updated_at: ?Carbon,
     *     min_android_version: string,
     *     play_store_published: bool,
     *     play_store_url: ?string,
     *     is_play_store_live: bool,
     *     download_page_url: string,
     *     apk_download_url: string,
     *     google_play_route_url: string,
     *     qr_svg_url: string
     * }
     */
    public function getStatus(): array
    {
        $apkDisk = self::DEFAULT_DISK;
        $apkPath = null;
        $apkFileName = null;
        $apkVersion = null;
        $apkBuildNumber = null;
        $apkFileSize = 0;
        $apkSha256 = null;
        $apkReleaseNotes = null;
        $apkUpdatedAt = null;
        $minAndroidVersion = '8.0';
        $playStorePublished = false;
        $playStoreUrl = null;

        try {
            if (Schema::hasTable('settings')) {
                $apkDisk = (string) (Setting::get(self::KEY_APK_DISK, self::DEFAULT_DISK) ?: self::DEFAULT_DISK);
                $apkPath = $this->nullableString(Setting::get(self::KEY_APK_PATH));
                $apkFileName = $this->nullableString(Setting::get(self::KEY_APK_ORIGINAL_NAME));
                $apkVersion = $this->nullableString(Setting::get(self::KEY_APK_VERSION));
                $apkBuildNumber = $this->nullableString(Setting::get(self::KEY_APK_BUILD_NUMBER));
                $apkFileSize = max(0, (int) Setting::get(self::KEY_APK_FILE_SIZE, 0));
                $apkSha256 = $this->nullableString(Setting::get(self::KEY_APK_SHA256));
                $apkReleaseNotes = $this->nullableString(Setting::get(self::KEY_APK_RELEASE_NOTES));
                $rawUpdatedAt = $this->nullableString(Setting::get(self::KEY_APK_UPDATED_AT));
                if ($rawUpdatedAt !== null) {
                    $apkUpdatedAt = Carbon::parse($rawUpdatedAt);
                }
                $minAndroidVersion = $this->nullableString(Setting::get(self::KEY_MIN_ANDROID_VERSION)) ?? '8.0';
                $playStorePublished = (bool) Setting::get(self::KEY_PLAY_STORE_PUBLISHED, false);
                $candidateUrl = $this->nullableString(Setting::get(self::KEY_PLAY_STORE_URL));
                $playStoreUrl = $this->isValidPlayStoreUrl($candidateUrl) ? $candidateUrl : null;
            }
        } catch (\Throwable) {
            // Fall back safely to unpublished / no-APK defaults when settings table is unavailable.
        }

        $hasApk = false;
        if ($apkPath !== null) {
            try {
                $hasApk = Storage::disk($apkDisk)->exists($apkPath);
                if ($hasApk && $apkFileSize === 0) {
                    $apkFileSize = (int) Storage::disk($apkDisk)->size($apkPath);
                }
            } catch (\Throwable) {
                $hasApk = false;
            }
        }

        $isPlayStoreLive = $playStorePublished && $playStoreUrl !== null;

        return [
            'has_apk' => $hasApk,
            'apk_disk' => $apkDisk,
            'apk_path' => $apkPath,
            'apk_file_name' => $apkFileName,
            'apk_version' => $apkVersion,
            'apk_build_number' => $apkBuildNumber,
            'apk_file_size' => $apkFileSize,
            'apk_formatted_size' => $hasApk && $apkFileSize > 0 ? $this->humanFileSize($apkFileSize) : null,
            'apk_sha256' => $apkSha256,
            'apk_release_notes' => $apkReleaseNotes,
            'apk_updated_at' => $apkUpdatedAt,
            'min_android_version' => $minAndroidVersion,
            'play_store_published' => $playStorePublished,
            'play_store_url' => $playStoreUrl,
            'is_play_store_live' => $isPlayStoreLive,
            'download_page_url' => route('app.download'),
            'apk_download_url' => route('app.download.apk'),
            'google_play_route_url' => route('app.download.google-play'),
            'qr_svg_url' => route('app.download.qr'),
        ];
    }

    /**
     * Check whether an APK file is currently stored and ready to download.
     */
    public function hasAvailableApk(): bool
    {
        return $this->getStatus()['has_apk'];
    }

    /**
     * Validate that a URL is an HTTPS Google Play Store link.
     */
    public function isValidPlayStoreUrl(?string $url): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        return $scheme === 'https' && in_array($host, self::ALLOWED_PLAY_HOSTS, true);
    }

    /**
     * Validate that an uploaded file is a genuine Android APK (ZIP archive with AndroidManifest.xml).
     */
    public function isValidApkFile(string $absolutePath): bool
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return false;
        }

        $handle = fopen($absolutePath, 'rb');
        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 4);
        fclose($handle);

        // APK files are ZIP archives starting with the local file header signature PK\x03\x04.
        if ($header !== "PK\x03\x04") {
            return false;
        }

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive;
            if ($zip->open($absolutePath) !== true) {
                return false;
            }

            $hasManifest = $zip->locateName('AndroidManifest.xml') !== false;
            $zip->close();

            return $hasManifest;
        }

        return $this->archiveContainsManifestWithoutZipExt($absolutePath);
    }

    /**
     * Store a newly uploaded APK release on the private disk and update distribution settings.
     *
     * @return array<string, mixed>
     */
    public function storeApk(
        UploadedFile $file,
        string $version,
        ?string $buildNumber = null,
        ?string $releaseNotes = null,
        ?string $minAndroidVersion = null
    ): array {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw new \RuntimeException('The uploaded APK file could not be read.', 422);
        }

        return $this->publishApkFromPath(
            sourcePath: $realPath,
            version: $version,
            buildNumber: $buildNumber,
            releaseNotes: $releaseNotes,
            minAndroidVersion: $minAndroidVersion,
            moveSource: false
        );
    }

    /**
     * Initialize a server-side chunked APK upload session bound to the authenticated user.
     *
     * @return array{
     *     upload_id: string,
     *     chunk_size: int,
     *     total_chunks: int,
     *     total_size: int,
     *     max_apk_size: int,
     *     expires_at: int
     * }
     */
    public function initializeChunkUpload(
        int $userId,
        string $originalFilename,
        int $totalSize,
        string $version,
        ?string $buildNumber = null,
        ?string $releaseNotes = null,
        ?string $minAndroidVersion = null
    ): array {
        $this->cleanupExpiredChunkUploads();

        if ($totalSize <= 0) {
            throw new \RuntimeException('The APK file is empty.', 422);
        }

        if ($totalSize > self::MAX_APK_SIZE_BYTES) {
            throw new \RuntimeException('The APK file must not exceed 256 MB.', 422);
        }

        if (! str_ends_with(strtolower(trim($originalFilename)), '.apk')) {
            throw new \RuntimeException('Only Android APK (.apk) files are accepted.', 422);
        }

        $totalChunks = (int) ceil($totalSize / self::CHUNK_SIZE_BYTES);
        if ($totalChunks < 1 || $totalChunks > self::MAX_UPLOAD_CHUNKS) {
            throw new \RuntimeException('The APK chunk count exceeds the allowed limit.', 422);
        }

        $uploadId = Str::uuid()->toString();
        $sessionDir = $this->chunkSessionDirectory($uploadId);
        $disk = Storage::disk(self::DEFAULT_DISK);

        if (! $disk->makeDirectory($sessionDir)) {
            throw new \RuntimeException('Unable to create temporary upload directory on the server.', 500);
        }

        $now = now()->timestamp;
        $expiresAt = $now + self::CHUNK_SESSION_TTL_SECONDS;

        $metadata = [
            'upload_id' => $uploadId,
            'user_id' => $userId,
            'original_filename' => $this->sanitizeDownloadFilename($originalFilename),
            'total_size' => $totalSize,
            'total_chunks' => $totalChunks,
            'chunk_size' => self::CHUNK_SIZE_BYTES,
            'apk_version' => trim($version),
            'apk_build_number' => $this->nullableString($buildNumber),
            'min_android_version' => $this->nullableString($minAndroidVersion),
            'apk_release_notes' => $this->nullableString($releaseNotes),
            'created_at' => $now,
            'expires_at' => $expiresAt,
        ];

        $metaJson = json_encode($metadata, JSON_THROW_ON_ERROR);
        if (! $disk->put($this->chunkMetaPath($uploadId), $metaJson)) {
            $disk->deleteDirectory($sessionDir);
            throw new \RuntimeException('Unable to persist upload session metadata.', 500);
        }

        return [
            'upload_id' => $uploadId,
            'chunk_size' => self::CHUNK_SIZE_BYTES,
            'total_chunks' => $totalChunks,
            'total_size' => $totalSize,
            'max_apk_size' => self::MAX_APK_SIZE_BYTES,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Validate and persist a single uploaded APK chunk using memory-efficient streaming.
     *
     * @return array{
     *     upload_id: string,
     *     chunk_index: int,
     *     bytes_written: int,
     *     chunk_sha256: string
     * }
     */
    public function storeChunk(
        string $uploadId,
        int $userId,
        int $chunkIndex,
        UploadedFile $chunkFile,
        ?string $expectedSha256 = null
    ): array {
        $session = $this->getAuthorizedChunkSession($uploadId, $userId);
        $totalChunks = (int) $session['total_chunks'];
        $totalSize = (int) $session['total_size'];

        if ($chunkIndex < 0 || $chunkIndex >= $totalChunks) {
            throw new \RuntimeException('Invalid chunk index for this upload session.', 422);
        }

        $expectedChunkSize = $this->expectedChunkSize($chunkIndex, $totalChunks, $totalSize);
        $sourcePath = $chunkFile->getRealPath();

        if (! is_string($sourcePath) || ! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new \RuntimeException('The uploaded chunk could not be read.', 422);
        }

        clearstatcache(true, $sourcePath);
        $actualSize = (int) filesize($sourcePath);

        if ($actualSize <= 0 || $actualSize > self::CHUNK_SIZE_BYTES) {
            throw new \RuntimeException('Chunk size must be between 1 byte and 512 KB.', 422);
        }

        if ($actualSize !== $expectedChunkSize) {
            throw new \RuntimeException(
                "Chunk {$chunkIndex} size mismatch (expected {$expectedChunkSize} bytes, received {$actualSize} bytes).",
                422
            );
        }

        $actualSha256 = hash_file('sha256', $sourcePath);
        if ($actualSha256 === false) {
            throw new \RuntimeException('Unable to compute chunk integrity checksum.', 500);
        }

        $normalizedExpectedSha256 = $this->nullableString($expectedSha256);
        if ($normalizedExpectedSha256 !== null && ! hash_equals(strtolower($normalizedExpectedSha256), $actualSha256)) {
            throw new \RuntimeException("Chunk {$chunkIndex} failed integrity verification.", 422);
        }

        $disk = Storage::disk(self::DEFAULT_DISK);
        $finalRelativePath = $this->chunkFilePath($uploadId, $chunkIndex);
        $finalAbsolutePath = $disk->path($finalRelativePath);
        $tempAbsolutePath = $finalAbsolutePath.'.tmp';

        $parentDir = dirname($finalAbsolutePath);
        if (! is_dir($parentDir) && ! mkdir($parentDir, 0755, true) && ! is_dir($parentDir)) {
            throw new \RuntimeException('Unable to prepare chunk storage directory.', 500);
        }

        $in = fopen($sourcePath, 'rb');
        $out = fopen($tempAbsolutePath, 'wb');

        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }
            if (is_resource($out)) {
                fclose($out);
            }
            throw new \RuntimeException('Unable to open stream for storing chunk.', 500);
        }

        try {
            $copied = stream_copy_to_stream($in, $out);
            fflush($out);
        } finally {
            fclose($in);
            fclose($out);
        }

        if ($copied === false || $copied !== $expectedChunkSize) {
            @unlink($tempAbsolutePath);
            throw new \RuntimeException('Failed to write the complete chunk payload to disk.', 500);
        }

        if (! @rename($tempAbsolutePath, $finalAbsolutePath)) {
            @unlink($tempAbsolutePath);
            throw new \RuntimeException('Failed to finalize chunk file on disk.', 500);
        }

        return [
            'upload_id' => $uploadId,
            'chunk_index' => $chunkIndex,
            'bytes_written' => $copied,
            'chunk_sha256' => $actualSha256,
        ];
    }

    /**
     * Stream-merge all uploaded chunks into a temporary APK, validate integrity and
     * AndroidManifest.xml, publish atomically, and clean up temporary chunk files.
     *
     * @return array<string, mixed>
     */
    public function finalizeChunkUpload(
        string $uploadId,
        int $userId,
        ?string $expectedFileSha256 = null
    ): array {
        $session = $this->getAuthorizedChunkSession($uploadId, $userId);
        $disk = Storage::disk(self::DEFAULT_DISK);
        $totalChunks = (int) $session['total_chunks'];
        $totalSize = (int) $session['total_size'];

        try {
            if ($totalSize <= 0 || $totalSize > self::MAX_APK_SIZE_BYTES) {
                throw new \RuntimeException('The assembled APK size exceeds the 256 MB limit.', 422);
            }

            for ($index = 0; $index < $totalChunks; $index++) {
                $chunkRelPath = $this->chunkFilePath($uploadId, $index);
                if (! $disk->exists($chunkRelPath)) {
                    throw new \RuntimeException("Missing uploaded chunk {$index}. Please retry the upload.", 422);
                }

                $chunkAbsPath = $disk->path($chunkRelPath);
                clearstatcache(true, $chunkAbsPath);
                $expectedSize = $this->expectedChunkSize($index, $totalChunks, $totalSize);
                $actualSize = (int) filesize($chunkAbsPath);

                if ($actualSize !== $expectedSize) {
                    throw new \RuntimeException("Uploaded chunk {$index} is corrupted or incomplete.", 422);
                }
            }

            $assembledRelPath = $this->chunkSessionDirectory($uploadId).'/assembled.apk.tmp';
            $assembledAbsPath = $disk->path($assembledRelPath);
            $out = fopen($assembledAbsPath, 'wb');

            if ($out === false) {
                throw new \RuntimeException('Unable to create temporary file for assembling APK chunks.', 500);
            }

            $bytesAssembled = 0;

            try {
                for ($index = 0; $index < $totalChunks; $index++) {
                    $chunkAbsPath = $disk->path($this->chunkFilePath($uploadId, $index));
                    $in = fopen($chunkAbsPath, 'rb');

                    if ($in === false) {
                        throw new \RuntimeException("Unable to read uploaded chunk {$index} during assembly.", 500);
                    }

                    try {
                        $copied = stream_copy_to_stream($in, $out);
                    } finally {
                        fclose($in);
                    }

                    if ($copied === false) {
                        throw new \RuntimeException("Failed while merging chunk {$index}.", 500);
                    }

                    $bytesAssembled += $copied;

                    if ($bytesAssembled > self::MAX_APK_SIZE_BYTES) {
                        throw new \RuntimeException('The assembled APK file must not exceed 256 MB.', 422);
                    }
                }

                fflush($out);
            } finally {
                fclose($out);
            }

            clearstatcache(true, $assembledAbsPath);
            $finalSize = (int) filesize($assembledAbsPath);

            if ($bytesAssembled !== $totalSize || $finalSize !== $totalSize) {
                throw new \RuntimeException(
                    "Assembled APK size mismatch (expected {$totalSize} bytes, assembled {$finalSize} bytes).",
                    422
                );
            }

            $normalizedExpectedHash = $this->nullableString($expectedFileSha256);
            if ($normalizedExpectedHash !== null) {
                $actualFileHash = hash_file('sha256', $assembledAbsPath);
                if ($actualFileHash === false || ! hash_equals(strtolower($normalizedExpectedHash), $actualFileHash)) {
                    throw new \RuntimeException('The assembled APK failed SHA-256 integrity verification.', 422);
                }
            }

            if (! $this->isValidApkFile($assembledAbsPath)) {
                throw new \RuntimeException(
                    'The uploaded file is not a valid Android APK package (missing ZIP/AndroidManifest.xml structure).',
                    422
                );
            }

            return $this->publishApkFromPath(
                sourcePath: $assembledAbsPath,
                version: (string) $session['apk_version'],
                buildNumber: $session['apk_build_number'] ?? null,
                releaseNotes: $session['apk_release_notes'] ?? null,
                minAndroidVersion: $session['min_android_version'] ?? null,
                moveSource: true
            );
        } finally {
            $disk->deleteDirectory($this->chunkSessionDirectory($uploadId));
        }
    }

    /**
     * Cancel an active chunked upload session and delete all temporary chunks.
     */
    public function cancelChunkUpload(string $uploadId, int $userId): bool
    {
        if (! Str::isUuid($uploadId)) {
            return false;
        }

        $disk = Storage::disk(self::DEFAULT_DISK);
        $metaPath = $this->chunkMetaPath($uploadId);

        if (! $disk->exists($metaPath)) {
            return false;
        }

        $session = $this->getAuthorizedChunkSession($uploadId, $userId);

        return $disk->deleteDirectory($this->chunkSessionDirectory((string) $session['upload_id']));
    }

    /**
     * Delete abandoned or expired temporary chunk upload sessions to prevent disk bloat.
     */
    public function cleanupExpiredChunkUploads(): int
    {
        $disk = Storage::disk(self::DEFAULT_DISK);
        if (! $disk->exists(self::CHUNK_STORAGE_DIRECTORY)) {
            return 0;
        }

        $deleted = 0;
        $now = now()->timestamp;

        foreach ($disk->directories(self::CHUNK_STORAGE_DIRECTORY) as $dir) {
            $uploadId = basename($dir);
            if (! Str::isUuid($uploadId)) {
                continue;
            }

            $metaPath = $this->chunkMetaPath($uploadId);
            $isExpired = false;

            if ($disk->exists($metaPath)) {
                $raw = $disk->get($metaPath);
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                $expiresAt = is_array($decoded) ? (int) ($decoded['expires_at'] ?? 0) : 0;
                $isExpired = $expiresAt <= 0 || $expiresAt < $now;
            } else {
                $absDir = $disk->path($dir);
                $mtime = is_dir($absDir) ? (int) @filemtime($absDir) : 0;
                $isExpired = $mtime > 0 && ($now - $mtime) > self::CHUNK_SESSION_TTL_SECONDS;
            }

            if ($isExpired && $disk->deleteDirectory($dir)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Delete the currently uploaded APK and clear APK release metadata.
     */
    public function deleteApk(): bool
    {
        $status = $this->getStatus();
        $deleted = false;

        if ($status['apk_path'] !== null && Storage::disk($status['apk_disk'])->exists($status['apk_path'])) {
            $deleted = Storage::disk($status['apk_disk'])->delete($status['apk_path']);
        }

        foreach ([
            self::KEY_APK_PATH,
            self::KEY_APK_ORIGINAL_NAME,
            self::KEY_APK_VERSION,
            self::KEY_APK_BUILD_NUMBER,
            self::KEY_APK_FILE_SIZE,
            self::KEY_APK_SHA256,
            self::KEY_APK_RELEASE_NOTES,
            self::KEY_APK_UPDATED_AT,
        ] as $key) {
            Setting::set($key, null, null, self::GROUP);
        }

        return $deleted;
    }

    /**
     * Update Google Play publication status and store listing metadata.
     */
    public function updateStoreSettings(
        bool $published,
        ?string $playStoreUrl,
        ?string $minAndroidVersion = null
    ): void {
        Setting::set(
            self::KEY_PLAY_STORE_PUBLISHED,
            $published,
            'boolean',
            self::GROUP,
            'Whether the Android app is published live on Google Play'
        );

        Setting::set(
            self::KEY_PLAY_STORE_URL,
            $this->nullableString($playStoreUrl),
            'string',
            self::GROUP,
            'Verified HTTPS Google Play Store listing URL'
        );

        if ($this->nullableString($minAndroidVersion) !== null) {
            Setting::set(
                self::KEY_MIN_ANDROID_VERSION,
                trim((string) $minAndroidVersion),
                'string',
                self::GROUP,
                'Minimum Android version required'
            );
        }
    }

    /**
     * Stream the latest APK download with hardened attachment headers.
     */
    public function downloadApkResponse(): StreamedResponse
    {
        $status = $this->getStatus();
        abort_unless($status['has_apk'] && $status['apk_path'] !== null, 404, 'No APK release is currently available.');

        $downloadName = $this->sanitizeDownloadFilename($status['apk_file_name'] ?? 'paamco-agent-latest.apk');

        return Storage::disk($status['apk_disk'])->download(
            $status['apk_path'],
            $downloadName,
            [
                'Content-Type' => 'application/vnd.android.package-archive',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]
        );
    }

    /**
     * Format byte sizes into a human-readable string (e.g., "24.6 MB").
     */
    public function humanFileSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        $units = ['KB', 'MB', 'GB'];
        $size = $bytes / 1024;
        $unitIndex = 0;

        while ($size >= 1024 && $unitIndex < count($units) - 1) {
            $size /= 1024;
            $unitIndex++;
        }

        return number_format($size, $size >= 10 ? 1 : 2).' '.$units[$unitIndex];
    }

    /**
     * Pure-PHP fallback to confirm a ZIP archive lists AndroidManifest.xml when ext-zip is unavailable.
     */
    private function archiveContainsManifestWithoutZipExt(string $absolutePath): bool
    {
        $needle = 'AndroidManifest.xml';
        $handle = fopen($absolutePath, 'rb');
        if ($handle === false) {
            return false;
        }

        $chunkSize = 1024 * 1024;
        $overlap = strlen($needle) + 64;
        $tail = '';
        $found = false;

        while (! feof($handle)) {
            $chunk = fread($handle, $chunkSize);
            if ($chunk === false) {
                break;
            }

            $buffer = $tail.$chunk;
            $offset = 0;

            while (($pos = strpos($buffer, $needle, $offset)) !== false) {
                // Verify the filename appears right after a ZIP local header (30 bytes) or central directory header (46 bytes).
                $localHeaderPos = $pos - 30;
                $centralHeaderPos = $pos - 46;

                if ($localHeaderPos >= 0 && substr($buffer, $localHeaderPos, 4) === "PK\x03\x04") {
                    $found = true;
                    break 2;
                }

                if ($centralHeaderPos >= 0 && substr($buffer, $centralHeaderPos, 4) === "PK\x01\x02") {
                    $found = true;
                    break 2;
                }

                $offset = $pos + 1;
            }

            $tail = strlen($buffer) > $overlap ? substr($buffer, -$overlap) : $buffer;
        }

        fclose($handle);

        return $found;
    }

    /**
     * Atomically place a validated APK file into private storage and update release settings.
     * Preserves the previous APK if copying or persisting settings fails.
     *
     * @return array<string, mixed>
     */
    private function publishApkFromPath(
        string $sourcePath,
        string $version,
        ?string $buildNumber = null,
        ?string $releaseNotes = null,
        ?string $minAndroidVersion = null,
        bool $moveSource = false
    ): array {
        $oldStatus = $this->getStatus();
        $disk = Storage::disk(self::DEFAULT_DISK);

        $normalizedVersion = ltrim(trim($version), 'vV');
        $safeVersionSlug = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $normalizedVersion), '.-') ?: 'latest';
        $timestamp = now()->format('YmdHis');
        $storedFilename = "agent-app-v{$safeVersionSlug}-{$timestamp}.apk";
        $path = self::STORAGE_DIRECTORY.'/'.$storedFilename;

        if ($disk->exists($path)) {
            $storedFilename = "agent-app-v{$safeVersionSlug}-{$timestamp}-".Str::lower(Str::random(6)).'.apk';
            $path = self::STORAGE_DIRECTORY.'/'.$storedFilename;
        }

        $downloadFilename = "paamco-agent-v{$safeVersionSlug}.apk";
        $disk->makeDirectory(self::STORAGE_DIRECTORY);
        $destinationPath = $disk->path($path);

        clearstatcache(true, $sourcePath);
        $expectedSize = (int) filesize($sourcePath);
        $sha256 = hash_file('sha256', $sourcePath) ?: null;

        $placed = $moveSource ? @rename($sourcePath, $destinationPath) : false;

        if (! $placed) {
            $in = fopen($sourcePath, 'rb');
            $out = fopen($destinationPath, 'wb');

            if ($in === false || $out === false) {
                if (is_resource($in)) {
                    fclose($in);
                }
                if (is_resource($out)) {
                    fclose($out);
                }
                throw new \RuntimeException('Unable to write APK file to private storage.', 500);
            }

            try {
                $copied = stream_copy_to_stream($in, $out);
                fflush($out);
            } finally {
                fclose($in);
                fclose($out);
            }

            if ($copied === false || $copied !== $expectedSize) {
                @unlink($destinationPath);
                throw new \RuntimeException('Failed to persist the complete APK file.', 500);
            }

            if ($moveSource) {
                @unlink($sourcePath);
            }
        }

        clearstatcache(true, $destinationPath);
        $fileSize = (int) filesize($destinationPath);

        if ($fileSize <= 0 || $fileSize !== $expectedSize) {
            @unlink($destinationPath);
            throw new \RuntimeException('Stored APK file verification failed.', 500);
        }

        try {
            DB::transaction(function () use (
                $path,
                $downloadFilename,
                $normalizedVersion,
                $buildNumber,
                $fileSize,
                $sha256,
                $releaseNotes,
                $minAndroidVersion
            ): void {
                Setting::set(self::KEY_APK_DISK, self::DEFAULT_DISK, 'string', self::GROUP, 'Filesystem disk storing the latest Android APK');
                Setting::set(self::KEY_APK_PATH, $path, 'string', self::GROUP, 'Relative path to the latest Android APK');
                Setting::set(self::KEY_APK_ORIGINAL_NAME, $downloadFilename, 'string', self::GROUP, 'Download filename presented to agents');
                Setting::set(self::KEY_APK_VERSION, $normalizedVersion, 'string', self::GROUP, 'Semantic version of the latest Android APK');
                Setting::set(self::KEY_APK_BUILD_NUMBER, $this->nullableString($buildNumber), 'string', self::GROUP, 'Build number of the latest Android APK');
                Setting::set(self::KEY_APK_FILE_SIZE, $fileSize, 'integer', self::GROUP, 'Size in bytes of the latest Android APK');
                Setting::set(self::KEY_APK_SHA256, $sha256, 'string', self::GROUP, 'SHA-256 integrity hash of the latest Android APK');
                Setting::set(self::KEY_APK_RELEASE_NOTES, $this->nullableString($releaseNotes), 'string', self::GROUP, 'Release notes shown on the download page');
                Setting::set(self::KEY_APK_UPDATED_AT, now()->toIso8601String(), 'string', self::GROUP, 'Timestamp when the current APK was uploaded');

                if ($this->nullableString($minAndroidVersion) !== null) {
                    Setting::set(self::KEY_MIN_ANDROID_VERSION, trim((string) $minAndroidVersion), 'string', self::GROUP, 'Minimum Android version required');
                }
            });
        } catch (\Throwable $e) {
            $disk->delete($path);
            Setting::clearRuntimeCache();
            throw $e;
        }

        // Remove the replaced APK file only after the new release is safely committed.
        if (
            $oldStatus['apk_path'] !== null
            && ($oldStatus['apk_path'] !== $path || $oldStatus['apk_disk'] !== self::DEFAULT_DISK)
            && Storage::disk($oldStatus['apk_disk'])->exists($oldStatus['apk_path'])
        ) {
            Storage::disk($oldStatus['apk_disk'])->delete($oldStatus['apk_path']);
        }

        return $this->getStatus();
    }

    /**
     * Load a chunked upload session and verify ownership and expiry.
     *
     * @return array<string, mixed>
     */
    private function getAuthorizedChunkSession(string $uploadId, int $userId): array
    {
        if (! Str::isUuid($uploadId)) {
            throw new \RuntimeException('Invalid upload session identifier.', 422);
        }

        $disk = Storage::disk(self::DEFAULT_DISK);
        $metaPath = $this->chunkMetaPath($uploadId);

        if (! $disk->exists($metaPath)) {
            throw new \RuntimeException('Upload session not found or already completed.', 404);
        }

        $raw = $disk->get($metaPath);
        $session = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($session) || (string) ($session['upload_id'] ?? '') !== $uploadId) {
            $disk->deleteDirectory($this->chunkSessionDirectory($uploadId));
            throw new \RuntimeException('Upload session metadata is corrupted.', 422);
        }

        if ((int) ($session['user_id'] ?? 0) !== $userId) {
            throw new \RuntimeException('You are not authorized to access this upload session.', 403);
        }

        if ((int) ($session['expires_at'] ?? 0) < now()->timestamp) {
            $disk->deleteDirectory($this->chunkSessionDirectory($uploadId));
            throw new \RuntimeException('Upload session expired. Please start the upload again.', 410);
        }

        return $session;
    }

    private function expectedChunkSize(int $chunkIndex, int $totalChunks, int $totalSize): int
    {
        if ($chunkIndex === $totalChunks - 1) {
            return $totalSize - (($totalChunks - 1) * self::CHUNK_SIZE_BYTES);
        }

        return self::CHUNK_SIZE_BYTES;
    }

    private function chunkSessionDirectory(string $uploadId): string
    {
        return self::CHUNK_STORAGE_DIRECTORY.'/'.$uploadId;
    }

    private function chunkMetaPath(string $uploadId): string
    {
        return $this->chunkSessionDirectory($uploadId).'/meta.json';
    }

    private function chunkFilePath(string $uploadId, int $chunkIndex): string
    {
        return $this->chunkSessionDirectory($uploadId).'/chunk_'.str_pad((string) $chunkIndex, 6, '0', STR_PAD_LEFT).'.part';
    }

    private function sanitizeDownloadFilename(string $filename): string
    {
        $basename = basename($filename);
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '-', $basename) ?: 'agent-app.apk';
        if (! str_ends_with(strtolower($clean), '.apk')) {
            $clean .= '.apk';
        }

        return $clean;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
