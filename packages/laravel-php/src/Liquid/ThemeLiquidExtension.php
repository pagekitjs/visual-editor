<?php

namespace PagekitStudio\Laravel\Liquid;

use Keepsuit\Liquid\Extensions\Extension;
use PagekitStudio\Laravel\Liquid\Filters\ThemeFilters;
use PagekitStudio\Laravel\Liquid\Tags\BlocksTag;
use PagekitStudio\Laravel\Liquid\Tags\ContentForSectionsTag;
use PagekitStudio\Laravel\Liquid\Tags\PlatformBlockTag;
use PagekitStudio\Laravel\Liquid\Tags\PlatformSlotTag;
use PagekitStudio\Laravel\Liquid\Tags\SectionTag;

class ThemeLiquidExtension extends Extension
{
    public function getTags(): array
    {
        return [
            BlocksTag::class,
            ContentForSectionsTag::class,
            SectionTag::class,
            PlatformBlockTag::class,
            PlatformSlotTag::class,
        ];
    }

    public function getFiltersProviders(): array
    {
        return [
            ThemeFilters::class,
        ];
    }
}
