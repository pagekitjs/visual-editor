<?php

namespace PagekitStudio\Laravel\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class ThemeAssetController extends Controller
{
    /** @var array<string, string> */
    private const MIME_TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'woff2' => 'font/woff2',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /**
     * Serve immutable content-addressed theme assets (`/_theme/{digest}/assets/{path}`).
     */
    public function show(string $digest, string $path): Response
    {
        $sanitized = ltrim(str_replace('\\', '/', $path), '/');

        if ($sanitized === '' || str_contains($sanitized, '..') || preg_match('/^[a-zA-Z0-9._\/-]+$/', $sanitized) !== 1) {
            abort(404);
        }

        $ext = strtolower(pathinfo($sanitized, PATHINFO_EXTENSION));

        if (! isset(self::MIME_TYPES[$ext])) {
            abort(404);
        }

        $fullPath = $this->resolveAssetPath($sanitized);

        if ($fullPath === null) {
            abort(404);
        }

        $contents = file_get_contents($fullPath);

        if ($contents === false) {
            abort(404);
        }

        return response($contents, 200, [
            'Content-Type' => self::MIME_TYPES[$ext],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Resolve a sanitized asset relative path against the configured
     * `pagekit-studio.theme_assets_path` or, if unset, any `themes/{slug}/assets`
     * directory inside the host application's `resources/` path.
     *
     * Always verifies the resolved file stays strictly inside its `assets` root
     * to prevent symlink or traversal escapes.
     */
    private function resolveAssetPath(string $sanitized): ?string
    {
        $configured = config('pagekit-studio.theme_assets_path');

        if (is_string($configured) && $configured !== '') {
            return $this->containedFile($configured, $sanitized);
        }

        $themesRoot = resource_path('themes');

        if (! is_dir($themesRoot)) {
            return null;
        }

        foreach (glob($themesRoot.'/*/assets', GLOB_ONLYDIR) ?: [] as $assetsDir) {
            $match = $this->containedFile($assetsDir, $sanitized);

            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    private function containedFile(string $baseDir, string $relativePath): ?string
    {
        $realBase = realpath($baseDir);

        if ($realBase === false) {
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
