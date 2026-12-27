<?php

namespace PagekitStudio\Blocks\Sources;

use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Blocks\BlockDefinitionBuilder;
use PagekitStudio\Blocks\Contracts\BlockSource;

/**
 * Collects blocks registered programmatically via `Studio::block(...)`
 * or declaratively via the package's `blocks` configuration list.
 */
final class ConfigBlockSource implements BlockSource
{
    /** @var array<string, BlockDefinition> */
    private array $definitions = [];

    /**
     * @param  iterable<BlockDefinition|BlockDefinitionBuilder>  $initial
     */
    public function __construct(iterable $initial = [])
    {
        foreach ($initial as $item) {
            $this->register($item);
        }
    }

    public function register(BlockDefinition|BlockDefinitionBuilder $definition): void
    {
        $built = $definition instanceof BlockDefinitionBuilder
            ? $definition->build()
            : $definition;

        $this->definitions[$built->type] = $built;
    }

    public function id(): string
    {
        return 'config';
    }

    public function definitions(BlockContext $context): iterable
    {
        return array_values($this->definitions);
    }

    public function fingerprint(BlockContext $context): string
    {
        if ($this->definitions === []) {
            return 'empty';
        }

        $payload = array_map(
            static fn (BlockDefinition $def): array => $def->toDescriptor(),
            $this->definitions,
        );

        return sha1((string) json_encode($payload));
    }
}
