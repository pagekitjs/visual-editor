<?php

namespace PagekitStudio\Laravel\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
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
use PagekitStudio\Contracts\HostBlock;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\StudioBootstrap;
use PagekitStudio\Liquid\Contracts\DropProvider;
use PagekitStudio\Liquid\Contracts\LiquidExtension;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\Liquid\HostBlockRegistry;
use PagekitStudio\Liquid\LiquidExtensionRegistry;
use PagekitStudio\Settings\SettingType;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\StudioManager;

/**
 * @method static void block(BlockDefinition|BlockDefinitionBuilder $definition)
 * @method static void registerSource(BlockSource $source)
 * @method static void registerDropProvider(DropProvider $provider)
 * @method static void drop(string $name, class-string<Drop> $dropClass, Closure $resolver, string $description = '', array $fields = [], array $extraAllowedClasses = [])
 * @method static DropRegistry drops()
 * @method static void contribute(AssetContributor|Closure(RenderRequest): Assets $contributor)
 * @method static AssetContributorRegistry assetContributors()
 * @method static void hostBlock(HostBlock $block)
 * @method static HostBlockRegistry hostBlocks()
 * @method static void liquidExtension(LiquidExtension $extension)
 * @method static LiquidExtensionRegistry liquidExtensions()
 * @method static void settingType(SettingType $type)
 * @method static SettingTypeRegistry settingTypes()
 * @method static BlockRegistry registry()
 * @method static BlockManifest manifest(BlockContext $context)
 * @method static StudioBootstrap editor(string $pageId, ?TenantContext $tenant = null, array $overrides = [])
 *
 * @see StudioManager
 */
class Studio extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return StudioManager::class;
    }
}
