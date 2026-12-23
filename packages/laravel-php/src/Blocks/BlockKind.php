<?php

namespace PagekitStudio\Laravel\Blocks;

enum BlockKind: string
{
    case Section = 'section';
    case Block = 'block';
    case Platform = 'platform';
}
