<?php

namespace PagekitStudio\Laravel;

use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockDefinition;
use PagekitStudio\Laravel\Blocks\BlockDefinitionBuilder;
use PagekitStudio\Laravel\Blocks\BlockManifest;
use PagekitStudio\Laravel\Blocks\BlockRegistry;
use PagekitStudio\Laravel\Blocks\Contracts\BlockSource;
use PagekitStudio\Laravel\Blocks\Sources\ConfigBlockSource;

final class StudioManager
{
    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly ConfigBlockSource $configSource,
    ) {}

    /**
     * Register a block definition (or fluent builder) from any host or third-party service provider.
     */
    public function block(BlockDefinition|BlockDefinitionBuilder $definition): void
    {
        $this->configSource->register($definition);
        $this->registry->flushMemoized();
    }

    /**
     * Register an additional `BlockSource` (e.g. Theme, Platform, or Plugin source).
     */
    public function registerSource(BlockSource $source): void
    {
        $this->registry->register($source);
    }

    public function registry(): BlockRegistry
    {
        return $this->registry;
    }

    public function manifest(BlockContext $context): BlockManifest
    {
        return $this->registry->resolve($context);
    }
}
