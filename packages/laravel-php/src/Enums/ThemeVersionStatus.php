<?php

namespace PagekitStudio\Laravel\Enums;

enum ThemeVersionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Deprecated = 'deprecated';
}
