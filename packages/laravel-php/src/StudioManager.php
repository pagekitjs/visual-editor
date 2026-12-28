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
use PagekitStudio\Blocks\Contracts\DefinesBlock;
use PagekitStudio\Blocks\Sources\ConfigBlockSource;
use PagekitStudio\Contracts\DynamicSourceProvider;
use PagekitStudio\Contracts\HostBlock;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\DynamicSourceItem;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\StudioBootstrap;
use PagekitStudio\Liquid\Contracts\DropProvider;
use PagekitStudio\Liquid\Contracts\LiquidExtension;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\Liquid\HostBlockRegistry;
use PagekitStudio\Liquid\LiquidExtensionRegistry;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Services\EditorBootstrap;
use PagekitStudio\Settings\SettingType;
use PagekitStudio\Settings\SettingTypeRegistry;
use RuntimeException;

final class StudioManager
{
    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly ConfigBlockSource $configSource,
        private readonly DropRegistry $dropRegistry = new DropRegistry,
        private readonly AssetContributorRegistry $assetContributors = new AssetContributorRegistry,
        private readonly HostBlockRegistry $hostBlocks = new HostBlockRegistry,
        private readonly LiquidExtensionRegistry $liquidExtensions = new LiquidExtensionRegistry,
        private readonly SettingTypeRegistry $settingTypes = new SettingTypeRegistry,
        private readonly ?EditorBootstrap $editorBootstrap = null,
        private readonly ?TenantContext $tenantContext = null,
        private readonly DynamicSourceRegistry $dynamicSources = new DynamicSourceRegistry,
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
     * Register an additional `BlockSource` (e.g. Theme, Host, or Plugin source).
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

    /**
     * Register a PHP-rendered `HostBlock` invoked via `{% host_block 'type' %}`.
     * If the block also implements `DefinesBlock`, its schema is automatically added to the manifest.
     */
    public function hostBlock(HostBlock $block): void
    {
        $this->hostBlocks->register($block);

        if ($block instanceof DefinesBlock) {
            $this->block($block->definition());
        }
    }

    public function hostBlocks(): HostBlockRegistry
    {
        return $this->hostBlocks;
    }

    /**
     * Register a custom `LiquidExtension` (tags, filter providers, and allowed Drop classes).
     */
    public function liquidExtension(LiquidExtension $extension): void
    {
        $this->liquidExtensions->register($extension);
    }

    public function liquidExtensions(): LiquidExtensionRegistry
    {
        return $this->liquidExtensions;
    }

    /**
     * Register a custom `SettingType` (validation, CSS serialization, hydration, and UI descriptor).
     */
    public function settingType(SettingType $type): void
    {
        $this->settingTypes->register($type);
    }

    public function settingTypes(): SettingTypeRegistry
    {
        return $this->settingTypes;
    }

    /**
     * Register a class-based `DynamicSourceProvider` for `list` field backend data binding.
     */
    public function registerDynamicSource(DynamicSourceProvider $provider): void
    {
        $this->dynamicSources->register($provider);
    }

    /**
     * Register a closure-backed dynamic list data source category.
     *
     * @param  Closure(TenantContext, string): list<DynamicSourceItem>  $list
     * @param  Closure(string, HydrationContext): list<array<string, mixed>>  $resolve
     */
    public function dynamicSource(
        string $id,
        string $label,
        Closure $list,
        Closure $resolve,
        ?string $kind = null,
        ?string $icon = null,
    ): void {
        $this->dynamicSources->define(
            id: $id,
            label: $label,
            list: $list,
            resolve: $resolve,
            kind: $kind,
            icon: $icon,
        );
    }

    public function dynamicSources(): DynamicSourceRegistry
    {
        return $this->dynamicSources;
    }

    public function registry(): BlockRegistry
    {
        return $this->registry;
    }

    public function manifest(BlockContext $context): BlockManifest
    {
        return $this->registry->resolve($context);
    }

    /**
     * Build the `StudioBootstrap` payload for opening the visual editor on `$pageId`.
     *
     * @param  array{
     *     endpoints?: array<string, string|null>,
     *     themePresets?: array<int, array<string, mixed>>,
     *     pickers?: array<string, array<int, array<string, mixed>>>,
     *     linkCategories?: array<int, array<string, mixed>>,
     *     dynamicSourceCategories?: array<int, array<string, mixed>>,
     *     config?: array<string, mixed>,
     * }  $overrides
     */
    public function editor(string $pageId, ?TenantContext $tenant = null, array $overrides = []): StudioBootstrap
    {
        if ($this->editorBootstrap === null) {
            throw new RuntimeException('EditorBootstrap is not configured. Bind PageStore and ThemeSettingsStore in your application container.');
        }

        $resolvedTenant = $tenant ?? $this->tenantContext;

        if ($resolvedTenant === null) {
            throw new RuntimeException('TenantContext is required to build an EditorBootstrap.');
        }

        return $this->editorBootstrap->forPage($resolvedTenant, $pageId, $overrides);
    }
}
