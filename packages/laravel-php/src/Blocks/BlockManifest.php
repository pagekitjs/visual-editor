<?php

namespace PagekitStudio\Laravel\Blocks;

final readonly class BlockManifest
{
    public const VERSION = 1;

    /**
     * @param  array<string, BlockDefinition>  $blocks  Keyed by canonical block type
     * @param  array<int, ManifestIssue>  $issues
     */
    public function __construct(
        public string $digest,
        public array $blocks,
        public array $issues = [],
        public int $version = self::VERSION,
    ) {}

    public function find(string $type): ?BlockDefinition
    {
        return $this->blocks[$type] ?? null;
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, $this->blocks);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'digest' => $this->digest,
            'blocks' => array_values(array_map(
                static fn (BlockDefinition $def): array => $def->toDescriptor(),
                $this->blocks,
            )),
            'issues' => array_map(
                static fn (ManifestIssue $issue): array => $issue->toArray(),
                $this->issues,
            ),
        ];
    }
}
