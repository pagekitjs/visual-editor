<?php

namespace PagekitStudio\Laravel\Support;

use PagekitStudio\Laravel\Contracts\TenantContext;

/**
 * Default single-tenant context used when a host application has not bound
 * its own multi-tenant `TenantContext` implementation.
 */
final class SingleTenantContext implements TenantContext
{
    public function id(): string|int
    {
        return 'default';
    }

    public function can(string $ability, mixed $subject = null): bool
    {
        return true;
    }
}
