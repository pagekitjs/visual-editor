<?php

namespace PagekitStudio\Enums;

enum ThemeVersionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Deprecated = 'deprecated';
}
