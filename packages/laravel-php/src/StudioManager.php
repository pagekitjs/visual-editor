<?php

namespace PagekitStudio;

use Closure;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Assets\AssetContributorRegistry;
use PagekitStudio\Assets\Assets;
use PagekitStudio\Assets\Contracts\AssetContributor;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Blocks\BlockDefinitionBuilder;
use PagekitStudio\Blocks\BlockManifest;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Contracts\BlockSource;
use PagekitStudio\Blocks\Sources\ConfigBlockSource;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Liquid\Contracts\DropProvider;
use PagekitStudio\Liquid\Drops\DropRegistry;

final class StudioManager
{
    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly ConfigBlockSource $configSource,
        private readonly DropRegistry $dropRegistry = new DropRegistry,
        private readonly AssetContributorRegistry $assetContributors = new AssetContributorRegistry,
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

    /**
     * Register a host `AssetContributor` (or inline closure) to contribute styles, scripts, or head tags.
     *
     * @param  AssetContributor|Closure(RenderRequest): Assets  $contributor
     */
    public function contribute(AssetContributor|Closure $contributor): void
    {
        if ($contributor instanceof Closure) {
            $this->assetContributors->define($contributor);

            return;
        }

        $this->assetContributors->register($contributor);
    }

    public function assetContributors(): AssetContributorRegistry
    {
        return $this->assetContributors;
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
