<?php

namespace PagekitStudio\Laravel\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockDefinition;
use PagekitStudio\Laravel\Blocks\BlockDefinitionBuilder;
use PagekitStudio\Laravel\Blocks\BlockManifest;
use PagekitStudio\Laravel\Blocks\BlockRegistry;
use PagekitStudio\Laravel\Blocks\Contracts\BlockSource;
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Liquid\Contracts\DropProvider;
use PagekitStudio\Laravel\Liquid\Drops\DropRegistry;
use PagekitStudio\Laravel\StudioManager;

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
