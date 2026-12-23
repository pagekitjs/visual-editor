<?php

namespace PagekitStudio\Laravel\Enums;

enum DocumentStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Scheduled = 'scheduled';
    case Archived = 'archived';
}
