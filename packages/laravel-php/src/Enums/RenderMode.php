<?php

namespace PagekitStudio\Laravel\Enums;

enum RenderMode: string
{
    case Live = 'live';
    case Preview = 'preview';
    case Editor = 'editor';
}
