<?php

namespace PagekitStudio\Laravel\Enums;

enum DocumentChannel: string
{
    case Web = 'web';
    case Email = 'email';
    case Form = 'form';
}
