<?php

namespace PagekitStudio\Liquid;

use Keepsuit\Liquid\Extensions\Extension;
use PagekitStudio\Liquid\Filters\ThemeFilters;
use PagekitStudio\Liquid\Tags\BlocksTag;
use PagekitStudio\Liquid\Tags\ContentForSectionsTag;
use PagekitStudio\Liquid\Tags\PlatformBlockTag;
use PagekitStudio\Liquid\Tags\PlatformSlotTag;
use PagekitStudio\Liquid\Tags\SectionTag;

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
