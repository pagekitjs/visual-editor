<?php

namespace PagekitStudio\Laravel;

use Closure;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockDefinition;
use PagekitStudio\Laravel\Blocks\BlockDefinitionBuilder;
use PagekitStudio\Laravel\Blocks\BlockManifest;
use PagekitStudio\Laravel\Blocks\BlockRegistry;
use PagekitStudio\Laravel\Blocks\Contracts\BlockSource;
use PagekitStudio\Laravel\Blocks\Sources\ConfigBlockSource;
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Liquid\Contracts\DropProvider;
use PagekitStudio\Laravel\Liquid\Drops\DropRegistry;

final class StudioManager
{
    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly ConfigBlockSource $configSource,
        private readonly DropRegistry $dropRegistry = new DropRegistry,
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

    /**
     * Register a host `DropProvider` to expose custom Liquid drops to theme templates.
     */
    public function registerDropProvider(DropProvider $provider): void
    {
        $this->dropRegistry->register($provider);
    }

    /**
     * Register a single custom Liquid drop via an inline closure resolver.
     *
     * @param  class-string<Drop>  $dropClass
     * @param  Closure(RenderRequest): mixed  $resolver
     * @param  list<string>  $fields
     * @param  list<class-string<Drop>>  $extraAllowedClasses
     */
    public function drop(
        string $name,
        string $dropClass,
        Closure $resolver,
        string $description = '',
        array $fields = [],
        array $extraAllowedClasses = [],
    ): void {
        $this->dropRegistry->define(
            name: $name,
            dropClass: $dropClass,
            resolver: $resolver,
            description: $description,
            fields: $fields,
            extraAllowedClasses: $extraAllowedClasses,
        );
    }

    public function drops(): DropRegistry
    {
        return $this->dropRegistry;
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
