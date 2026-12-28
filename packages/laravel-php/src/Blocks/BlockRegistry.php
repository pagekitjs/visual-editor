<?php

namespace PagekitStudio\Blocks;

use Closure;
use PagekitStudio\Blocks\Contracts\BlockSource;
use PagekitStudio\Contracts\CacheStore;
use PagekitStudio\Support\TenantCacheKey;
use RuntimeException;

final class BlockRegistry
{
    /** @var array<string, BlockSource> */
    private array $sources = [];

    /** @var array<string, BlockManifest> */
    private array $memoized = [];

    /**
     * @param  (Closure(string): void)|null  $onWarning
     */
    public function __construct(
        private readonly ?CacheStore $cache = null,
        private readonly bool $strictCollisions = false,
        private readonly int $cacheTtlSeconds = 3600,
        private readonly ?Closure $onWarning = null,
    ) {}

    public function register(BlockSource $source): void
    {
        $this->sources[$source->id()] = $source;
        $this->memoized = [];
    }

    /**
     * @return array<string, BlockSource>
     */
    public function sources(): array
    {
        return $this->sources;
    }

    public function resolve(BlockContext $context): BlockManifest
    {
        $cacheKey = $this->cacheKey($context);

        if (isset($this->memoized[$cacheKey])) {
            return $this->memoized[$cacheKey];
        }

        if ($this->cache !== null) {
            /** @var BlockManifest|null $cached */
            $cached = $this->cache->get($cacheKey);

            if ($cached instanceof BlockManifest) {
                return $this->memoized[$cacheKey] = $cached;
            }
        }

        $manifest = $this->buildManifest($context);
        $this->memoized[$cacheKey] = $manifest;

        if ($this->cache !== null) {
            $this->cache->put($cacheKey, $manifest, $this->cacheTtlSeconds);
        }

        return $manifest;
    }

    public function find(BlockContext $context, string $type): ?BlockDefinition
    {
        return $this->resolve($context)->find($type);
    }

    public function forget(BlockContext $context): void
    {
        $cacheKey = $this->cacheKey($context);
        unset($this->memoized[$cacheKey]);

        if ($this->cache !== null) {
            $this->cache->forget($cacheKey);
        }
    }

    public function flushMemoized(): void
    {
        $this->memoized = [];
    }

    public function cacheKey(BlockContext $context): string
    {
        $fingerprints = [];

        foreach ($this->sources as $sourceId => $source) {
            $fingerprints[$sourceId] = $source->fingerprint($context);
        }

        ksort($fingerprints);

        return TenantCacheKey::manifest(
            $context->tenantId,
            sha1((string) json_encode($fingerprints)),
        );
    }

    private function buildManifest(BlockContext $context): BlockManifest
    {
        /** @var array<string, BlockDefinition> $merged */
        $merged = [];
        /** @var array<int, ManifestIssue> $issues */
        $issues = [];

        foreach ($this->sources as $source) {
            foreach ($source->definitions($context) as $definition) {
                $existing = $merged[$definition->type] ?? null;

                if ($existing !== null && str_starts_with($existing->type, 'platform:')) {
                    $message = "Block source [{$source->id()}] attempted to override protected platform block [{$definition->type}].";

                    if ($this->strictCollisions) {
                        throw new RuntimeException($message);
                    }

                    if ($this->onWarning !== null) {
                        ($this->onWarning)($message);
                    }
                    $issues[] = new ManifestIssue(
                        blockType: $definition->type,
                        code: 'protected_platform_override',
                        message: $message,
                        severity: 'warning',
                    );

                    continue;
                }

                $merged[$definition->type] = $definition;
            }
        }

        $issues = array_merge($issues, $this->validateReferences($merged));

        $serialized = array_map(
            static fn (BlockDefinition $def): array => $def->toDescriptor(),
            $merged,
        );
        $digest = sha1((string) json_encode($serialized));

        return new BlockManifest(
            digest: $digest,
            blocks: $merged,
            issues: $issues,
        );
    }

    /**
     * Validate cross-references (`accepts` patterns & preset child block types)
     * so broken theme manifests are surfaced early as `ManifestIssue`s.
     *
     * @param  array<string, BlockDefinition>  $blocks
     * @return array<int, ManifestIssue>
     */
    private function validateReferences(array $blocks): array
    {
        $issues = [];
        $allTypes = array_keys($blocks);

        foreach ($blocks as $def) {
            foreach ($def->accepts as $pattern) {
                if (! $this->matchesAnyType($pattern, $allTypes)) {
                    $issues[] = new ManifestIssue(
                        blockType: $def->type,
                        code: 'unmatched_accepts_pattern',
                        message: "Block [{$def->type}] accepts pattern [{$pattern}] which matches no registered block.",
                        severity: 'warning',
                    );
                }
            }

            foreach ($def->presets as $preset) {
                $presetBlocks = is_array($preset['blocks'] ?? null) ? $preset['blocks'] : [];
                $this->validatePresetBlocks($def->type, $presetBlocks, $blocks, $issues);
            }
        }

        return $issues;
    }

    /**
     * Recursively validate preset block references against the global block registry.
     *
     * @param  array<int, mixed>  $presetBlocks
     * @param  array<string, BlockDefinition>  $blocks
     * @param  array<int, ManifestIssue>  $issues
     */
    private function validatePresetBlocks(
        string $ownerType,
        array $presetBlocks,
        array $blocks,
        array &$issues,
    ): void {
        foreach ($presetBlocks as $child) {
            if (! is_array($child) || ! is_string($child['type'] ?? null)) {
                continue;
            }

            $childType = $child['type'];

            if (! array_key_exists($childType, $blocks)) {
                $issues[] = new ManifestIssue(
                    blockType: $ownerType,
                    code: 'unknown_preset_block',
                    message: "Preset in [{$ownerType}] references unknown block [{$childType}].",
                    severity: 'warning',
                );
            }

            if (is_array($child['blocks'] ?? null)) {
                $this->validatePresetBlocks($ownerType, $child['blocks'], $blocks, $issues);
            }
        }
    }

    /**
     * @param  array<int, string>  $types
     */
    private function matchesAnyType(string $pattern, array $types): bool
    {
        if ($pattern === '*') {
            return $types !== [];
        }

        if (! str_contains($pattern, '*')) {
            return in_array($pattern, $types, true);
        }

        $regex = '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/';

        foreach ($types as $type) {
            if (preg_match($regex, $type) === 1) {
                return true;
            }
        }

        return false;
    }
}
