<?php

namespace App\Studio;

use PagekitStudio\Laravel\Contracts\TenantContext;

/**
 * Single-tenant demo context for the local playground.
 *
 * In a multi-tenant production app, resolve the active Workspace/Team from the
 * current route, subdomain, or authenticated user instead.
 */
final class DemoTenantContext implements TenantContext
{
    public function id(): string
    {
        return 'demo';
    }

    public function can(string $ability, mixed $subject = null): bool
    {
        return true;
    }
}
