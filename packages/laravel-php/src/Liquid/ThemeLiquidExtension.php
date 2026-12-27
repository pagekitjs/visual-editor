<?php

namespace PagekitStudio\Liquid;

use Keepsuit\Liquid\Extensions\Extension;
use PagekitStudio\Liquid\Filters\ThemeFilters;
use PagekitStudio\Liquid\Tags\BlocksTag;
use PagekitStudio\Liquid\Tags\ContentForFooterTag;
use PagekitStudio\Liquid\Tags\ContentForHeaderTag;
use PagekitStudio\Liquid\Tags\ContentForSectionsTag;
use PagekitStudio\Liquid\Tags\ContentForTag;
use PagekitStudio\Liquid\Tags\HostBlockTag;
use PagekitStudio\Liquid\Tags\RegionTag;

class ThemeLiquidExtension extends Extension
{
    public function getTags(): array
    {
        return [
            BlocksTag::class,
            ContentForHeaderTag::class,
            ContentForSectionsTag::class,
            ContentForFooterTag::class,
            ContentForTag::class,
            RegionTag::class,
            HostBlockTag::class,
        ];
    }

    public function getFiltersProviders(): array
    {
        return [
            ThemeFilters::class,
        ];
    }
}
