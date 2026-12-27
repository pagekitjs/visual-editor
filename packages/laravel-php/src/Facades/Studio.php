<?php

namespace PagekitStudio\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Blocks\BlockDefinitionBuilder;
use PagekitStudio\Blocks\BlockManifest;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Contracts\BlockSource;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Liquid\Contracts\DropProvider;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\StudioManager;

/**
 * @method static void block(BlockDefinition|BlockDefinitionBuilder $definition)
 * @method static void registerSource(BlockSource $source)
 * @method static void registerDropProvider(DropProvider $provider)
 * @method static void drop(string $name, class-string<Drop> $dropClass, Closure $resolver, string $description = '', array $fields = [], array $extraAllowedClasses = [])
 * @method static DropRegistry drops()
 * @method static BlockRegistry registry()
 * @method static BlockManifest manifest(BlockContext $context)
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
