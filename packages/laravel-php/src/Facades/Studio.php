<?php

namespace PagekitStudio\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockDefinition;
use PagekitStudio\Laravel\Blocks\BlockDefinitionBuilder;
use PagekitStudio\Laravel\Blocks\BlockManifest;
use PagekitStudio\Laravel\Blocks\BlockRegistry;
use PagekitStudio\Laravel\Blocks\Contracts\BlockSource;
use PagekitStudio\Laravel\StudioManager;

/**
 * @method static void block(BlockDefinition|BlockDefinitionBuilder $definition)
 * @method static void registerSource(BlockSource $source)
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
