<?php

namespace PagekitStudio\Themes;

use FilesystemIterator;
use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Loads theme packages from disk or `ThemeStorage`.
 *
 * Keeps only text files (`.liquid`, `.json`, `.css`, `.js`, `.svg`, etc.) in memory;
 * binary assets (images, fonts, videos) are tracked via a lightweight `assetIndex`
 * (`size`, `mtime`) so cold opens stay fast and binary bytes are never CRLF-rewritten.
 */
class ThemePackageLoader
{
    public const STORAGE_SCHEME = 'storage://';

    /** @var array<string, true> */
    private const TEXT_EXTENSIONS = [
        'liquid' => true,
        'json' => true,
        'css' => true,
        'js' => true,
        'mjs' => true,
        'svg' => true,
        'txt' => true,
        'md' => true,
        'map' => true,
    ];

    public function __construct(
        private readonly ?string $basePath = null,
    ) {}

    public static function isTextFile(string $relativePath): bool
    {
        $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        return $ext === '' || isset(self::TEXT_EXTENSIONS[$ext]);
    }

    /**
     * Load a theme package from either a `storage://{tenantId}/{themeId}/{version}` locator
     * or a local directory path.
     */
    public function loadFromLocator(string $locator, ?ThemeStorage $storage = null): ThemePackage
    {
        if (str_starts_with($locator, self::STORAGE_SCHEME)) {
            if ($storage === null) {
                throw new RuntimeException("ThemeStorage is required to load storage locator: {$locator}");
            }

            $parts = explode('/', substr($locator, strlen(self::STORAGE_SCHEME)), 3);

            if (count($parts) !== 3 || in_array('', $parts, true)) {
                throw new RuntimeException("Malformed theme storage locator: {$locator}");
            }

            return $this->loadFromStorage($storage, $parts[0], $parts[1], $parts[2]);
        }

        $path = is_dir($locator)
            ? $locator
            : ($this->basePath !== null ? rtrim($this->basePath, '/\\').DIRECTORY_SEPARATOR.ltrim($locator, '/\\') : $locator);

        return $this->loadFromDirectory($path);
    }

    /**
     * Load a versioned theme package from any `ThemeStorage` driver (local disk, S3, R2, composite).
     */
    public function loadFromStorage(
        ThemeStorage $storage,
        string|int|null $tenantId,
        string $themeId,
        string $version,
    ): ThemePackage {
        $files = $storage->listFiles($tenantId, $themeId, $version);
        $tenantSegment = $tenantId === null ? 'shared' : (string) $tenantId;

        if ($files === []) {
            throw new RuntimeException("Theme package not found in ThemeStorage: {$tenantSegment}/{$themeId}@{$version}");
        }

        return $this->buildPackageFromFiles(
            filesPath: self::STORAGE_SCHEME."{$tenantSegment}/{$themeId}/{$version}",
            files: $files,
        );
    }

    /**
     * Load a theme package folder from disk and compute a deterministic SHA-256 digest
     * without loading binary media files into PHP memory.
     */
    public function loadFromDirectory(string $directory): ThemePackage
    {
        $realDir = realpath($directory);

        if ($realDir === false || ! is_dir($realDir)) {
            throw new RuntimeException("Theme package directory does not exist: {$directory}");
        }

        [$files, $assetIndex] = $this->readDirectory($realDir);

        return $this->buildPackageFromFiles(
            filesPath: $this->normalizeStoredPath($realDir),
            files: $files,
            assetIndex: $assetIndex,
        );
    }

    /**
     * @param  array<string, string>  $files
     * @param  array<string, array{size: int, mtime: int}>  $assetIndex
     */
    public function buildPackageFromFiles(string $filesPath, array $files, array $assetIndex = []): ThemePackage
    {
        ksort($files);
        ksort($assetIndex);

        $digestContext = hash_init('sha256');

        foreach ($files as $relativePath => $contents) {
            hash_update($digestContext, $relativePath."\0".$contents."\0");
        }

        foreach ($assetIndex as $relativePath => $meta) {
            hash_update($digestContext, $relativePath."\0".$meta['size']."\0".$meta['mtime']."\0");
        }

        $digest = 'sha256:'.hash_final($digestContext);

        $manifest = $this->decodeJsonFile($files, 'theme.json', required: true);
        $settingsSchema = $this->decodeJsonFile($files, 'settings.schema.json', required: false);

        $layouts = [];
        $sections = [];
        $templates = [];
        $regions = [];
        $bundles = [];
        $migrations = [];

        foreach ($files as $relativePath => $contents) {
            if (str_starts_with($relativePath, 'layouts/')) {
                $layoutName = substr($relativePath, strlen('layouts/'));
                $layouts[$layoutName] = $contents;

                continue;
            }

            if (str_starts_with($relativePath, 'sections/')) {
                $parts = explode('/', substr($relativePath, strlen('sections/')), 2);

                if (count($parts) === 2) {
                    [$sectionType, $fileName] = $parts;
                    $sections[$sectionType] ??= [
                        'schema' => null,
                        'web' => null,
                        'style' => null,
                        'script' => null,
                    ];

                    if ($fileName === 'schema.json') {
                        $sections[$sectionType]['schema'] = $this->decodeJsonString($contents, $relativePath);
                    } elseif ($fileName === 'web.liquid') {
                        $sections[$sectionType]['web'] = $contents;
                    } elseif ($fileName === 'style.css') {
                        $sections[$sectionType]['style'] = $contents;
                    } elseif ($fileName === 'script.js') {
                        $sections[$sectionType]['script'] = $contents;
                    }
                }

                continue;
            }

            if (str_starts_with($relativePath, 'templates/') && str_ends_with($relativePath, '.json')) {
                $key = basename($relativePath, '.json');
                $templates[$key] = $this->decodeJsonString($contents, $relativePath);

                continue;
            }

            if (str_starts_with($relativePath, 'regions/') && str_ends_with($relativePath, '.json')) {
                $key = basename($relativePath, '.json');
                $regions[$key] = $this->decodeJsonString($contents, $relativePath);

                continue;
            }

            if (str_starts_with($relativePath, 'bundles/') && str_ends_with($relativePath, '.json')) {
                $key = basename($relativePath, '.json');
                $bundles[$key] = $this->decodeJsonString($contents, $relativePath);

                continue;
            }

            if (str_starts_with($relativePath, 'migrations/') && str_ends_with($relativePath, '.json')) {
                $migrations[] = $this->decodeJsonString($contents, $relativePath);
            }
        }

        ksort($layouts);
        ksort($sections);
        ksort($templates);
        ksort($regions);
        ksort($bundles);

        return new ThemePackage(
            filesPath: $filesPath,
            digest: $digest,
            manifest: $manifest,
            settingsSchema: $settingsSchema,
            sections: $sections,
            layouts: $layouts,
            templates: $templates,
            bundles: $bundles,
            migrations: $migrations,
            files: $files,
            regions: $regions,
            assetIndex: $assetIndex,
        );
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, array{size: int, mtime: int}>}
     */
    private function readDirectory(string $realDir): array
    {
        $files = [];
        $assetIndex = [];
        $prefixLen = strlen($realDir);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realDir, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $fullPath = $file->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($fullPath, $prefixLen)), '/');

            if (! self::isTextFile($relative)) {
                $assetIndex[$relative] = [
                    'size' => (int) $file->getSize(),
                    'mtime' => (int) $file->getMTime(),
                ];

                continue;
            }

            $contents = file_get_contents($fullPath);

            if ($contents === false) {
                throw new RuntimeException("Unable to read theme file: {$relative}");
            }

            $files[$relative] = str_replace("\r\n", "\n", $contents);
        }

        return [$files, $assetIndex];
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, mixed>
     */
    private function decodeJsonFile(array $files, string $path, bool $required): array
    {
        if (! array_key_exists($path, $files)) {
            if ($required) {
                throw new RuntimeException("Theme package is missing required file: {$path}");
            }

            return [];
        }

        return $this->decodeJsonString($files[$path], $path);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonString(string $json, string $path): array
    {
        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            throw new RuntimeException("Invalid JSON in theme file: {$path}");
        }

        $result = [];

        foreach ($decoded as $k => $v) {
            $result[(string) $k] = $v;
        }

        return $result;
    }

    private function normalizeStoredPath(string $realDir): string
    {
        if ($this->basePath !== null) {
            $base = realpath($this->basePath);

            if ($base !== false && str_starts_with($realDir, $base)) {
                return ltrim(str_replace('\\', '/', substr($realDir, strlen($base))), '/');
            }
        }

        return str_replace('\\', '/', $realDir);
    }
}
