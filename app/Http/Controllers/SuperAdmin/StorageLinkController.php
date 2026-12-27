<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class StorageLinkController extends Controller
{
    /**
     * Inspect storage links on GET (strictly read-only) and apply link mutations on POST.
     */
    public function __invoke(Request $request): View|JsonResponse
    {
        $isMutation = $request->isMethod('post');
        $force = $isMutation && $request->boolean('force');
        $replaceDirectory = $isMutation && $request->boolean('replace_directory');

        /** @var array<string, string> $links */
        $links = config('filesystems.links', [
            public_path('storage') => storage_path('app/public'),
        ]);

        $results = [];
        foreach ($links as $link => $target) {
            $results[] = $isMutation
                ? $this->ensureStorageLink($link, $target, $force, $replaceDirectory)
                : $this->inspectStorageLink($link, $target);
        }

        if ($isMutation) {
            AuditLog::record(
                event: 'storage_link_checked',
                description: 'Super Admin executed the private storage link maintenance action.',
                auditable: Auth::user(),
                user: Auth::user(),
                newValues: ['results' => $results, 'force' => $force, 'replace_directory' => $replaceDirectory]
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'results' => $results,
                'fallback_route' => url('/storage'),
            ]);
        }

        return view('superadmin.storage-link', [
            'results' => $results,
            'fallbackUrl' => url('/storage'),
        ]);
    }

    /**
     * Read-only inspection of a configured storage link without mutating the filesystem.
     *
     * @return array{link: string, target: string, status: string, message: string}
     */
    protected function inspectStorageLink(string $link, string $target): array
    {
        if ($this->isLinkPath($link)) {
            if ($this->pointsToTarget($link, $target)) {
                return [
                    'link' => $link,
                    'target' => $target,
                    'status' => 'already_linked',
                    'message' => 'Storage link is already configured and valid.',
                ];
            }

            return [
                'link' => $link,
                'target' => $target,
                'status' => 'broken_link',
                'message' => 'A symbolic link exists at the link path but does not point to the expected target directory. Submit a relink action to repair it.',
            ];
        }

        if (is_dir($link)) {
            if ($this->isDirectoryEffectivelyEmpty($link)) {
                return [
                    'link' => $link,
                    'target' => $target,
                    'status' => 'empty_directory',
                    'message' => 'An empty directory exists at the link path. Submit the link action to replace it with a symbolic link.',
                ];
            }

            return [
                'link' => $link,
                'target' => $target,
                'status' => 'directory_exists',
                'message' => 'A non-empty directory exists at the link path instead of a symbolic link. Existing files remain untouched; missing files are served automatically via the /storage fallback route, or you can convert this directory into a symlink.',
            ];
        }

        if (file_exists($link)) {
            return [
                'link' => $link,
                'target' => $target,
                'status' => 'conflict',
                'message' => 'A regular file exists at the link path and cannot be replaced automatically.',
            ];
        }

        return [
            'link' => $link,
            'target' => $target,
            'status' => 'missing',
            'message' => 'Storage symbolic link has not been created yet. Submit the relink action to create it.',
        ];
    }

    /**
     * Ensure a single configured storage link exists and points to its target directory.
     *
     * @return array{link: string, target: string, status: string, message: string}
     */
    protected function ensureStorageLink(
        string $link,
        string $target,
        bool $force,
        bool $replaceDirectory
    ): array {
        File::ensureDirectoryExists($target);

        if ($this->isLinkPath($link)) {
            if (! $force && $this->pointsToTarget($link, $target)) {
                return [
                    'link' => $link,
                    'target' => $target,
                    'status' => 'already_linked',
                    'message' => 'Storage link is already configured and valid.',
                ];
            }

            $this->removeLink($link);
        } elseif (is_dir($link)) {
            if ($this->isDirectoryEffectivelyEmpty($link)) {
                File::deleteDirectory($link);
            } elseif ($replaceDirectory) {
                $this->mergeDirectoryFiles($link, $target);
                File::deleteDirectory($link);
            } else {
                return [
                    'link' => $link,
                    'target' => $target,
                    'status' => 'directory_exists',
                    'message' => 'A non-empty directory exists at the link path instead of a symbolic link. Existing files remain untouched; missing files are served automatically via the /storage fallback route, or you can convert this directory into a symlink.',
                ];
            }
        } elseif (file_exists($link)) {
            return [
                'link' => $link,
                'target' => $target,
                'status' => 'conflict',
                'message' => 'A regular file exists at the link path and cannot be replaced automatically.',
            ];
        }

        try {
            app('files')->link($target, $link);
        } catch (Throwable $exception) {
            Log::warning('Storage symlink creation failed; falling back to /storage route.', [
                'link' => $link,
                'target' => $target,
                'error' => $exception->getMessage(),
            ]);

            return [
                'link' => $link,
                'target' => $target,
                'status' => 'fallback_active',
                'message' => 'Symlink creation failed on this host ('.$exception->getMessage().'). The built-in /storage fallback route will serve stored images directly.',
            ];
        }

        if (! $this->pointsToTarget($link, $target)) {
            if ($this->isLinkPath($link)) {
                $this->removeLink($link);
            }

            return [
                'link' => $link,
                'target' => $target,
                'status' => 'fallback_active',
                'message' => 'Symbolic link could not be verified after creation. The built-in /storage fallback route will serve stored images directly.',
            ];
        }

        return [
            'link' => $link,
            'target' => $target,
            'status' => 'linked',
            'message' => 'Storage link has been created and connected successfully.',
        ];
    }

    /**
     * Determine whether the path is a symbolic link or Windows directory junction.
     */
    protected function isLinkPath(string $path): bool
    {
        if (is_link($path)) {
            return true;
        }

        if (! windows_os()) {
            return false;
        }

        $parentReal = realpath(dirname($path));
        if ($parentReal === false) {
            return false;
        }

        $canonicalPath = $this->normalizePath($parentReal.DIRECTORY_SEPARATOR.basename($path));
        $resolvedPath = realpath($path);

        if ($resolvedPath !== false) {
            return $this->normalizePath($resolvedPath) !== $canonicalPath;
        }

        $target = @readlink($path);

        return is_string($target) && $this->normalizePath($target) !== $canonicalPath;
    }

    /**
     * Verify that the link resolves to the expected target directory.
     */
    protected function pointsToTarget(string $link, string $target): bool
    {
        $resolvedTarget = realpath($target);
        if ($resolvedTarget === false) {
            return false;
        }

        $resolvedLink = realpath($link);
        if ($resolvedLink === false) {
            return false;
        }

        if (windows_os()) {
            $linkTarget = @readlink($link);
            if (is_string($linkTarget)) {
                $resolvedLinkTarget = realpath($linkTarget);
                if ($resolvedLinkTarget !== false) {
                    $resolvedLink = $resolvedLinkTarget;
                }
            }
        }

        return $this->normalizePath($resolvedLink) === $this->normalizePath($resolvedTarget);
    }

    /**
     * Remove a symlink or Windows junction without deleting files in its target directory.
     */
    protected function removeLink(string $link): void
    {
        if (windows_os() && is_dir($link)) {
            @rmdir($link);

            return;
        }

        @unlink($link);
    }

    /**
     * Check whether a real directory has no user files (ignoring only .gitignore).
     */
    protected function isDirectoryEffectivelyEmpty(string $directory): bool
    {
        $entries = @scandir($directory);
        if ($entries === false) {
            return false;
        }

        foreach ($entries as $entry) {
            if (in_array($entry, ['.', '..', '.gitignore'], true)) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * Safely merge files from a static directory into the target directory, preserving whichever copy is newer.
     */
    protected function mergeDirectoryFiles(string $sourceDirectory, string $targetDirectory): void
    {
        foreach (File::allFiles($sourceDirectory, true) as $file) {
            $relativePath = $file->getRelativePathname();
            if ($file->getFilename() === '.gitignore') {
                continue;
            }

            $sourcePath = $file->getPathname();
            $destination = $targetDirectory.DIRECTORY_SEPARATOR.$relativePath;

            $shouldCopy = ! file_exists($destination);
            if (! $shouldCopy) {
                $sourceMtime = @filemtime($sourcePath);
                $destMtime = @filemtime($destination);
                $shouldCopy = $sourceMtime !== false && ($destMtime === false || $sourceMtime > $destMtime);
            }

            if ($shouldCopy) {
                File::ensureDirectoryExists(dirname($destination));
                if (! File::copy($sourcePath, $destination)) {
                    throw new \RuntimeException("Failed to merge file [{$relativePath}] into target storage directory.");
                }
            }
        }
    }

    /**
     * Normalize filesystem paths for cross-platform comparison.
     */
    protected function normalizePath(string $path): string
    {
        $normalized = rtrim(str_replace('\\', '/', $path), '/');

        return windows_os() ? strtolower($normalized) : $normalized;
    }
}
