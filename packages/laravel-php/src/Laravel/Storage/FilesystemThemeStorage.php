<?php

namespace PagekitStudio\Laravel\Storage;

use Illuminate\Contracts\Filesystem\Filesystem;
use InvalidArgumentException;
use PagekitStudio\Storage\Contracts\WritableThemeStorage;
use PagekitStudio\Storage\Data\ThemeDescriptor;
use PagekitStudio\Themes\ThemePackageLoader;

/**
 * Tenant-aware, versioned theme & schema storage backed by any Laravel `Filesystem` disk
 * (local, S3, Cloudflare R2, DigitalOcean Spaces, etc.).
 *
 * Resolution order for any read:
 *   1. `{root}/{tenantsPrefix}/{tenantId}/themes/{themeId}/{version}/...` (tenant-owned / forked)
 *   2. `{root}/{sharedPrefix}/themes/{themeId}/{version}/...`            (shared / first-party)
 */
final class FilesystemThemeStorage implements WritableThemeStorage
{
    private const SAFE_SEGMENT = '/^[a-zA-Z0-9._-]+$/';

    public function __construct(
        private readonly Filesystem $disk,
        private readonly string $root = 'studio',
        private readonly string $tenantsPrefix = 'tenants',
        private readonly string $sharedPrefix = 'shared',
    ) {}

    public function getTheme(string|int|null $tenantId, string $themeId, ?string $version = null): ?ThemeDescriptor
    {
        $resolvedVersion = $version ?? $this->latestVersion($tenantId, $themeId);

        if ($resolvedVersion === null) {
            return null;
        }

        $location = $this->resolveVersionLocation($tenantId, $themeId, $resolvedVersion);

        if ($location === null) {
            return null;
        }

        $meta = $this->readJson($location['base'].'/theme.json') ?? [];

        return new ThemeDescriptor(
            id: $themeId,
            version: $resolvedVersion,
            name: (string) ($meta['name'] ?? $themeId),
            digest: (string) ($meta['digest'] ?? $this->fingerprint($tenantId, $themeId, $resolvedVersion)),
            tenantId: $location['isShared'] ? null : $tenantId,
            isShared: $location['isShared'],
            meta: is_array($meta['meta'] ?? null) ? $meta['meta'] : [],
        );
    }

    public function listThemes(string|int|null $tenantId): array
    {
        $descriptors = [];

        foreach ($this->listThemeIdsIn($this->sharedThemesRoot()) as $themeId) {
            $desc = $this->getTheme($tenantId, $themeId);
            if ($desc !== null) {
                $descriptors[$themeId] = $desc;
            }
        }

        if ($tenantId !== null) {
            foreach ($this->listThemeIdsIn($this->tenantThemesRoot($tenantId)) as $themeId) {
                $desc = $this->getTheme($tenantId, $themeId);
                if ($desc !== null) {
                    $descriptors[$themeId] = $desc;
                }
            }
        }

        return array_values($descriptors);
    }

    public function listVersions(string|int|null $tenantId, string $themeId): array
    {
        $safeTheme = $this->assertSafeSegment($themeId, 'themeId');
        $versions = [];

        $dirs = [$this->sharedThemesRoot()."/{$safeTheme}"];
        if ($tenantId !== null) {
            $dirs[] = $this->tenantThemesRoot($tenantId)."/{$safeTheme}";
        }

        foreach ($dirs as $dir) {
            foreach ($this->disk->directories($dir) as $versionPath) {
                $ver = basename($versionPath);
                if (preg_match(self::SAFE_SEGMENT, $ver) === 1) {
                    $versions[$ver] = $ver;
                }
            }
        }

        $list = array_values($versions);
        usort($list, static fn (string $a, string $b): int => version_compare($b, $a));

        return $list;
    }

    public function getSectionSchemas(string|int|null $tenantId, string $themeId, string $version): array
    {
        $location = $this->resolveVersionLocation($tenantId, $themeId, $version);

        if ($location === null) {
            return [];
        }

        $sectionsDir = $location['base'].'/sections';
        $schemas = [];

        $bundled = $this->readJson($location['base'].'/sections.json');

        if (is_array($bundled)) {
            foreach ($bundled as $type => $schema) {
                if (is_string($type) && is_array($schema)) {
                    $schemas[$type] = $schema;
                }
            }

            return $schemas;
        }

        foreach ($this->disk->directories($sectionsDir) as $sectionDir) {
            $sectionType = basename($sectionDir);
            $parsed = $this->readJson("{$sectionDir}/schema.json");

            if (is_array($parsed)) {
                $schemas[$sectionType] = $parsed;
            }
        }

        ksort($schemas);

        return $schemas;
    }

    public function getSettingsSchema(string|int|null $tenantId, string $themeId, string $version): array
    {
        $location = $this->resolveVersionLocation($tenantId, $themeId, $version);

        if ($location === null) {
            return [];
        }

        $schema = $this->readJson($location['base'].'/settings.schema.json');

        return is_array($schema) ? $schema : [];
    }

    public function getTemplate(string|int|null $tenantId, string $themeId, string $version, string $relativePath): ?string
    {
        $location = $this->resolveVersionLocation($tenantId, $themeId, $version);

        if ($location === null) {
            return null;
        }

        $safeRelative = $this->assertSafeRelativePath($relativePath);
        $fullPath = $location['base'].'/'.$safeRelative;

        if (! $this->disk->exists($fullPath)) {
            return null;
        }

        $contents = $this->disk->get($fullPath);

        return is_string($contents) ? $contents : null;
    }

    public function listFiles(string|int|null $tenantId, string $themeId, string $version): array
    {
        $location = $this->resolveVersionLocation($tenantId, $themeId, $version);

        if ($location === null) {
            return [];
        }

        $prefix = rtrim($location['base'], '/').'/';
        $files = [];

        foreach ($this->disk->allFiles($location['base']) as $fullPath) {
            $normalized = str_replace('\\', '/', $fullPath);

            if (! str_starts_with($normalized, $prefix)) {
                continue;
            }

            $relative = substr($normalized, strlen($prefix));

            if (! ThemePackageLoader::isTextFile($relative)) {
                continue;
            }

            $contents = $this->disk->get($fullPath);

            if (is_string($contents)) {
                $files[$relative] = str_replace("\r\n", "\n", $contents);
            }
        }

        ksort($files);

        return $files;
    }

    public function fingerprint(string|int|null $tenantId, string $themeId, string $version): string
    {
        $location = $this->resolveVersionLocation($tenantId, $themeId, $version);

        if ($location === null) {
            return "missing:{$themeId}:{$version}";
        }

        $meta = $this->readJson($location['base'].'/theme.json');

        if (is_array($meta) && is_string($meta['digest'] ?? null) && $meta['digest'] !== '') {
            return ($location['isShared'] ? 'shared:' : "tenant:{$tenantId}:").$meta['digest'];
        }

        $schemas = $this->getSectionSchemas($tenantId, $themeId, $version);

        return sha1($location['base'].':'.json_encode($schemas));
    }

    public function putThemeVersion(
        string|int|null $tenantId,
        string $themeId,
        string $version,
        string $name,
        array $sectionSchemas,
        array $settingsSchema = [],
        array $templates = [],
        array $meta = [],
    ): ThemeDescriptor {
        $safeTheme = $this->assertSafeSegment($themeId, 'themeId');
        $safeVersion = $this->assertSafeSegment($version, 'version');

        $isShared = $tenantId === null;
        $base = $isShared
            ? $this->sharedThemesRoot()."/{$safeTheme}/{$safeVersion}"
            : $this->tenantThemesRoot($tenantId)."/{$safeTheme}/{$safeVersion}";

        foreach ($sectionSchemas as $type => $schema) {
            $safeType = $this->assertSafeSegment((string) $type, 'sectionType');
            $this->disk->put(
                "{$base}/sections/{$safeType}/schema.json",
                (string) json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            );
        }

        $this->disk->put(
            "{$base}/settings.schema.json",
            (string) json_encode($settingsSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );

        foreach ($templates as $relativePath => $contents) {
            $safeRelative = $this->assertSafeRelativePath($relativePath);
            $this->disk->put("{$base}/{$safeRelative}", $contents);
        }

        $digest = 'sha256:'.hash('sha256', (string) json_encode([
            'sections' => $sectionSchemas,
            'settings' => $settingsSchema,
            'templates' => $templates,
            'version' => $safeVersion,
        ]));

        $this->disk->put(
            "{$base}/theme.json",
            (string) json_encode([
                'id' => $safeTheme,
                'slug' => $safeTheme,
                'version' => $safeVersion,
                'name' => $name,
                'digest' => $digest,
                'meta' => $meta,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );

        return new ThemeDescriptor(
            id: $safeTheme,
            version: $safeVersion,
            name: $name,
            digest: $digest,
            tenantId: $tenantId,
            isShared: $isShared,
            meta: $meta,
        );
    }

    public function putRawFiles(
        string|int|null $tenantId,
        string $themeId,
        string $version,
        array $files,
    ): ThemeDescriptor {
        $safeTheme = $this->assertSafeSegment($themeId, 'themeId');
        $safeVersion = $this->assertSafeSegment($version, 'version');

        $isShared = $tenantId === null;
        $base = $isShared
            ? $this->sharedThemesRoot()."/{$safeTheme}/{$safeVersion}"
            : $this->tenantThemesRoot($tenantId)."/{$safeTheme}/{$safeVersion}";

        ksort($files);
        $digestContext = hash_init('sha256');

        foreach ($files as $relativePath => $contents) {
            $safeRelative = $this->assertSafeRelativePath($relativePath);
            $normalized = ThemePackageLoader::isTextFile($safeRelative)
                ? str_replace("\r\n", "\n", $contents)
                : $contents;
            $this->disk->put("{$base}/{$safeRelative}", $normalized);
            hash_update($digestContext, $safeRelative."\0".$normalized."\0");
        }

        $digest = 'sha256:'.hash_final($digestContext);
        $manifest = $this->readJson("{$base}/theme.json") ?? [];

        return new ThemeDescriptor(
            id: $safeTheme,
            version: $safeVersion,
            name: (string) ($manifest['name'] ?? $safeTheme),
            digest: $digest,
            tenantId: $tenantId,
            isShared: $isShared,
            meta: $manifest,
        );
    }

    public function deleteThemeVersion(string|int|null $tenantId, string $themeId, string $version): bool
    {
        $safeTheme = $this->assertSafeSegment($themeId, 'themeId');
        $safeVersion = $this->assertSafeSegment($version, 'version');

        $base = $tenantId === null
            ? $this->sharedThemesRoot()."/{$safeTheme}/{$safeVersion}"
            : $this->tenantThemesRoot($tenantId)."/{$safeTheme}/{$safeVersion}";

        return $this->disk->deleteDirectory($base);
    }

    private function latestVersion(string|int|null $tenantId, string $themeId): ?string
    {
        $versions = $this->listVersions($tenantId, $themeId);

        return $versions[0] ?? null;
    }

    /**
     * @return array{base: string, isShared: bool}|null
     */
    private function resolveVersionLocation(string|int|null $tenantId, string $themeId, string $version): ?array
    {
        $safeTheme = $this->assertSafeSegment($themeId, 'themeId');
        $safeVersion = $this->assertSafeSegment($version, 'version');

        if ($tenantId !== null) {
            $tenantBase = $this->tenantThemesRoot($tenantId)."/{$safeTheme}/{$safeVersion}";

            if ($this->versionExists($tenantBase)) {
                return ['base' => $tenantBase, 'isShared' => false];
            }
        }

        $sharedBase = $this->sharedThemesRoot()."/{$safeTheme}/{$safeVersion}";

        if ($this->versionExists($sharedBase)) {
            return ['base' => $sharedBase, 'isShared' => true];
        }

        return null;
    }

    private function versionExists(string $base): bool
    {
        return $this->disk->exists("{$base}/theme.json")
            || $this->disk->exists("{$base}/sections.json")
            || $this->disk->directories("{$base}/sections") !== [];
    }

    private function tenantThemesRoot(string|int $tenantId): string
    {
        $safeTenant = $this->assertSafeSegment((string) $tenantId, 'tenantId');

        return trim($this->root, '/').'/'.trim($this->tenantsPrefix, '/')."/{$safeTenant}/themes";
    }

    private function sharedThemesRoot(): string
    {
        return trim($this->root, '/').'/'.trim($this->sharedPrefix, '/').'/themes';
    }

    /**
     * @return array<int, string>
     */
    private function listThemeIdsIn(string $root): array
    {
        $ids = [];

        foreach ($this->disk->directories($root) as $dir) {
            $id = basename($dir);
            if (preg_match(self::SAFE_SEGMENT, $id) === 1) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return array<string|int, mixed>|null
     */
    private function readJson(string $path): ?array
    {
        if (! $this->disk->exists($path)) {
            return null;
        }

        $raw = $this->disk->get($path);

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

        if (
            $normalized === ''
            || str_starts_with($normalized, '/')
            || str_contains($normalized, "\0")
        ) {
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
