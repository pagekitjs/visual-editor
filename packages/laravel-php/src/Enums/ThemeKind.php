<?php

namespace PagekitStudio\Laravel\Enums;

enum ThemeKind: string
{
    case FirstParty = 'first_party';
    case Marketplace = 'marketplace';
    case WorkspaceFork = 'workspace_fork';
}
