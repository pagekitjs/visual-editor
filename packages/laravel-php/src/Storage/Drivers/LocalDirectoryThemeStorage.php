<?php

namespace PagekitStudio\Laravel\Storage\Drivers;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use PagekitStudio\Laravel\Storage\Contracts\ThemeStorage;
use PagekitStudio\Laravel\Storage\Data\ThemeDescriptor;

/**
 * Read-only `ThemeStorage` driver serving first-party themes directly from a
 * local directory such as `resources/themes/`.
 *
 * Expects each child directory `{root}/{slug}/` to contain `theme.json`,
 * `settings.schema.json`, `layouts/`, `sections/{type}/schema.json`, etc.
 */
final class LocalDirectoryThemeStorage implements ThemeStorage
{
    private const SAFE_SEGMENT = '/^[a-zA-Z0-9._-]+$/';

    public function __construct(
        private readonly string $baseDirectory,
    ) {}

    public function getTheme(string|int|null $tenantId, string $themeId, ?string $version = null): ?ThemeDescriptor
    {
        $dir = $this->resolveThemeDirectory($themeId);

        if ($dir === null) {
            return null;
        }

        $manifest = $this->readJson("{$dir}/theme.json");

        if ($manifest === null) {
            return null;
        }

        $semver = (string) ($manifest['version'] ?? $manifest['semver'] ?? '1.0.0');

        if ($version !== null && $version !== $semver) {
            return null;
        }

        return new ThemeDescriptor(
            id: $themeId,
            version: $semver,
            name: (string) ($manifest['name'] ?? $themeId),
            digest: $this->fingerprint($tenantId, $themeId, $semver),
            tenantId: null,
            isShared: true,
            meta: $manifest,
        );
    }

    public function listThemes(string|int|null $tenantId): array
    {
        if (! is_dir($this->baseDirectory)) {
            return [];
        }

        $themes = [];
        $entries = scandir($this->baseDirectory);

        if (! is_array($entries)) {
            return [];
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || preg_match(self::SAFE_SEGMENT, $entry) !== 1) {
                continue;
            }

            $desc = $this->getTheme($tenantId, $entry);

            if ($desc !== null) {
                $themes[] = $desc;
            }
        }

        return $themes;
    }

    public function listVersions(string|int|null $tenantId, string $themeId): array
    {
        $desc = $this->getTheme($tenantId, $themeId);

        return $desc !== null ? [$desc->version] : [];
    }

    public function getSectionSchemas(string|int|null $tenantId, string $themeId, string $version): array
    {
        $dir = $this->resolveMatchingDirectory($tenantId, $themeId, $version);

        if ($dir === null || ! is_dir("{$dir}/sections")) {
            return [];
        }

        $schemas = [];
        $entries = scandir("{$dir}/sections");

        if (! is_array($entries)) {
            return [];
        }

        foreach ($entries as $sectionType) {
            if ($sectionType === '.' || $sectionType === '..') {
                continue;
            }

            $schemaPath = "{$dir}/sections/{$sectionType}/schema.json";

            if (! is_file($schemaPath)) {
                continue;
            }

            $parsed = $this->readJson($schemaPath);

            if (is_array($parsed)) {
                $schemas[$sectionType] = $parsed;
            }
        }

        ksort($schemas);

        return $schemas;
    }

    public function getSettingsSchema(string|int|null $tenantId, string $themeId, string $version): array
    {
        $dir = $this->resolveMatchingDirectory($tenantId, $themeId, $version);

        if ($dir === null) {
            return [];
        }

        return $this->readJson("{$dir}/settings.schema.json") ?? [];
    }

    public function getTemplate(string|int|null $tenantId, string $themeId, string $version, string $relativePath): ?string
    {
        $dir = $this->resolveMatchingDirectory($tenantId, $themeId, $version);

        if ($dir === null) {
            return null;
        }

        $safeRelative = $this->assertSafeRelativePath($relativePath);
        $fullPath = "{$dir}/{$safeRelative}";

        if (! is_file($fullPath)) {
            return null;
        }

        $contents = file_get_contents($fullPath);

        return is_string($contents) ? str_replace("\r\n", "\n", $contents) : null;
    }

    public function listFiles(string|int|null $tenantId, string $themeId, string $version): array
    {
        $dir = $this->resolveMatchingDirectory($tenantId, $themeId, $version);

        if ($dir === null) {
            return [];
        }

        $realDir = realpath($dir);

        if ($realDir === false) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realDir, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $fullPath = $file->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen($realDir))), '/');
            $contents = file_get_contents($fullPath);

            if ($contents !== false) {
                $files[$relative] = str_replace("\r\n", "\n", $contents);
            }
        }

        ksort($files);

        return $files;
    }

    public function fingerprint(string|int|null $tenantId, string $themeId, string $version): string
    {
        $files = $this->listFiles($tenantId, $themeId, $version);

        if ($files === []) {
            return "missing:{$themeId}:{$version}";
        }

        $ctx = hash_init('sha256');

        foreach ($files as $relativePath => $contents) {
            hash_update($ctx, $relativePath."\0".$contents."\0");
        }

        return 'local:sha256:'.hash_final($ctx);
    }

    private function resolveThemeDirectory(string $themeId): ?string
    {
        $safeTheme = $this->assertSafeSegment($themeId, 'themeId');
        $dir = rtrim($this->baseDirectory, '/\\').DIRECTORY_SEPARATOR.$safeTheme;

        return is_dir($dir) ? $dir : null;
    }

    private function resolveMatchingDirectory(string|int|null $tenantId, string $themeId, string $version): ?string
    {
        $dir = $this->resolveThemeDirectory($themeId);

        if ($dir === null) {
            return null;
        }

        $manifest = $this->readJson("{$dir}/theme.json");

        if ($manifest === null) {
            return null;
        }

        $semver = (string) ($manifest['version'] ?? $manifest['semver'] ?? '1.0.0');

        return $semver === $version ? $dir : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $raw = file_get_contents($path);

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function assertSafeSegment(string $segment, string $label): string
    {
        if (
            $segment === ''
            || $segment === '.'
            || $segment === '..'
            || str_contains($segment, '..')
            || preg_match(self::SAFE_SEGMENT, $segment) !== 1
        ) {
            throw new InvalidArgumentException("Invalid {$label} segment [{$segment}].");
        }

        return $segment;
    }

    private function assertSafeRelativePath(string $relativePath): string
    {
        $normalized = str_replace('\\', '/', trim($relativePath));

        if ($normalized === '' || str_starts_with($normalized, '/') || str_contains($normalized, "\0")) {
            throw new InvalidArgumentException("Invalid relative theme path [{$relativePath}].");
        }

        $parts = explode('/', $normalized);

        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new InvalidArgumentException("Path traversal detected in theme path [{$relativePath}].");
            }
        }

        return implode('/', $parts);
    }
}
