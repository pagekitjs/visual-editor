<?php

namespace PagekitStudio\Laravel\Contracts;

use PagekitStudio\Laravel\Liquid\Drops\MenuDrop;

interface MenuResolver
{
    /**
     * Resolve a batch of menu handles into `MenuDrop` instances for the active tenant,
     * computing `current` / `active` / `child_current` states against `$requestPath`.
     *
     * @param  list<string>  $handles
     * @return array<string, MenuDrop>
     */
    public function resolve(array $handles, string $requestPath = '/'): array;
}
