<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicStorageController extends Controller
{
    /**
     * Extensions blocked from being served through the public storage fallback route.
     *
     * @var array<int, string>
     */
    private const BLOCKED_EXTENSIONS = [
        'php',
        'phtml',
        'phar',
        'php3',
        'php4',
        'php5',
        'php7',
        'php8',
        'phps',
        'cgi',
        'pl',
        'py',
        'rb',
        'sh',
        'bash',
        'exe',
        'bat',
        'cmd',
        'msi',
        'dll',
        'asp',
        'aspx',
        'jsp',
        'html',
        'htm',
        'xhtml',
        'svg',
        'js',
        'mjs',
    ];

    /**
     * Safely serve a file from the public storage disk when the public/storage symlink is absent.
     */
    public function __invoke(string $path): StreamedResponse
    {
        $normalizedPath = ltrim(str_replace('\\', '/', $path), '/');

        $this->abortIfUnsafePath($normalizedPath);

        $disk = Storage::disk('public');

        if (! $disk->exists($normalizedPath)) {
            abort(404);
        }

        $rootPath = realpath($disk->path(''));
        $fullPath = realpath($disk->path($normalizedPath));

        if (
            $rootPath === false
            || $fullPath === false
            || ! str_starts_with($fullPath, $rootPath.DIRECTORY_SEPARATOR)
            || ! is_file($fullPath)
        ) {
            abort(404);
        }

        $headers = [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $mimeType = $disk->mimeType($normalizedPath);
        if (is_string($mimeType) && $mimeType !== '') {
            $headers['Content-Type'] = $mimeType;
        }

        return $disk->response($normalizedPath, null, $headers);
    }

    /**
     * Abort with 404 for empty, traversal, hidden, or executable file paths.
     */
    private function abortIfUnsafePath(string $normalizedPath): void
    {
        if ($normalizedPath === '' || str_ends_with($normalizedPath, '/') || str_contains($normalizedPath, "\0")) {
            abort(404);
        }

        foreach (explode('/', $normalizedPath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                abort(404);
            }
        }

        $extension = strtolower(pathinfo($normalizedPath, PATHINFO_EXTENSION));
        if ($extension !== '' && in_array($extension, self::BLOCKED_EXTENSIONS, true)) {
            abort(404);
        }
    }
}
