<?php

namespace PagekitStudio\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Storage\Contracts\ThemeStorage;

/**
 * Serves theme-scoped static assets with strict path containment and MIME allow-listing.
 *
 * Supports two routes:
 * - `/_theme/{theme}/{digest}/assets/{path}`: immutable, content-addressed cache headers
 * - `/_theme/{theme}/assets/{path}`: stable URL for stored page JSON references (ETag + short cache)
 */
class ThemeAssetController extends Controller
{
    /** @var array<string, string> */
    public const DEFAULT_MIME_TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'mjs' => 'application/javascript; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'map' => 'application/json; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
    ];

    /**
     * Extensions that are NEVER served even if a host attempts to allow-list them.
     *
     * @var array<int, string>
     */
    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'phar', 'html', 'htm', 'xhtml', 'xml', 'exe', 'sh', 'bat', 'cmd', 'env',
    ];

    /**
     * Serve immutable content-addressed theme assets (`/_theme/{theme}/{digest}/assets/{path}`).
     */
    public function showVersioned(
        Request $request,
        ThemeStorage $storage,
        TenantContext $tenant,
        string $theme,
        string $digest,
        string $path,
    ): Response {
        return $this->serveAsset($request, $storage, $tenant, $theme, $path, immutable: true);
    }

    /**
     * Serve stable theme-scoped assets (`/_theme/{theme}/assets/{path}`) with ETag validation.
     */
    public function showStable(
        Request $request,
        ThemeStorage $storage,
        TenantContext $tenant,
        string $theme,
        string $path,
    ): Response {
        return $this->serveAsset($request, $storage, $tenant, $theme, $path, immutable: false);
    }

    private function serveAsset(
        Request $request,
        ThemeStorage $storage,
        TenantContext $tenant,
        string $theme,
        string $path,
        bool $immutable,
    ): Response {
        if (preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $theme) !== 1) {
            abort(404);
        }

        $sanitized = ltrim(str_replace('\\', '/', $path), '/');

        if ($sanitized === '' || str_contains($sanitized, '..') || preg_match('/^[a-zA-Z0-9._\/-]+$/', $sanitized) !== 1) {
            abort(404);
        }

        $ext = strtolower(pathinfo($sanitized, PATHINFO_EXTENSION));
        $mimeTypes = $this->allowedMimeTypes();

        if (in_array($ext, self::BLOCKED_EXTENSIONS, true) || ! isset($mimeTypes[$ext])) {
            abort(404);
        }

        $contents = $this->readAssetContents($storage, $tenant, $theme, $sanitized);

        if ($contents === null) {
            abort(404);
        }

        $etag = '"'.sha1($contents).'"';
        $headers = [
            'Content-Type' => $mimeTypes[$ext],
            'ETag' => $etag,
            'Cache-Control' => $immutable
                ? 'public, max-age=31536000, immutable'
                : 'public, max-age=300, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (! $immutable && $request->headers->get('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        return response($contents, 200, $headers);
    }

    /**
     * Resolve asset bytes strictly for the requested `$theme` ID — never scanning across other themes.
     */
    private function readAssetContents(
        ThemeStorage $storage,
        TenantContext $tenant,
        string $theme,
        string $sanitized,
    ): ?string {
        // 1. Resolve via ThemeStorage (supports local directory, disk, S3, R2, composite)
        $descriptor = $storage->getTheme($tenant->id(), $theme);

        if ($descriptor !== null) {
            $fromStorage = $storage->getTemplate($tenant->id(), $theme, $descriptor->version, "assets/{$sanitized}");

            if ($fromStorage !== null) {
                return $fromStorage;
            }
        }

        // 2. Configured explicit path (either a themes root containing `{theme}/assets` or a single theme's assets dir)
        $configured = config('pagekit-studio.theme_assets_path');

        if (is_string($configured) && $configured !== '') {
            $themeScoped = $this->containedFile($configured.DIRECTORY_SEPARATOR.$theme.DIRECTORY_SEPARATOR.'assets', $sanitized);

            if ($themeScoped !== null) {
                $bytes = file_get_contents($themeScoped);

                return $bytes !== false ? $bytes : null;
            }

            $direct = $this->containedFile($configured, $sanitized);

            if ($direct !== null) {
                $bytes = file_get_contents($direct);

                return $bytes !== false ? $bytes : null;
            }

            return null;
        }

        // 3. Default Laravel convention: `resources/themes/{theme}/assets/{path}` (strictly scoped by `{theme}`)
        $themeAssetsDir = resource_path("themes/{$theme}/assets");
        $match = $this->containedFile($themeAssetsDir, $sanitized);

        if ($match === null) {
            return null;
        }

        $bytes = file_get_contents($match);

        return $bytes !== false ? $bytes : null;
    }

    /**
     * @return array<string, string>
     */
    private function allowedMimeTypes(): array
    {
        $configured = config('pagekit-studio.asset_mime_types');

        if (is_array($configured) && $configured !== []) {
            $merged = self::DEFAULT_MIME_TYPES;

            foreach ($configured as $ext => $mime) {
                if (is_string($ext) && is_string($mime)) {
                    $cleanExt = strtolower(ltrim($ext, '.'));

                    if (! in_array($cleanExt, self::BLOCKED_EXTENSIONS, true)) {
                        $merged[$cleanExt] = $mime;
                    }
                }
            }

            return $merged;
        }

        return self::DEFAULT_MIME_TYPES;
    }

    private function containedFile(string $baseDir, string $relativePath): ?string
    {
        $realBase = realpath($baseDir);

        if ($realBase === false || ! is_dir($realBase)) {
            return null;
        }

        $realFile = realpath($realBase.DIRECTORY_SEPARATOR.$relativePath);

        if ($realFile === false || ! is_file($realFile)) {
            return null;
        }

        $prefix = rtrim($realBase, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return str_starts_with($realFile, $prefix) ? $realFile : null;
    }
}
