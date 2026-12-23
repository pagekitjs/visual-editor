<?php

namespace PagekitStudio\Laravel\Contracts;

/**
 * Host-bound multi-tenancy contract.
 *
 * Packages resolve the active tenant exclusively through this interface rather
 * than inspecting `auth()` or application-specific Workspace/Team models.
 */
interface TenantContext
{
    /**
     * Canonical identifier for the active tenant (e.g. workspace ULID/UUID/int).
     */
    public function id(): string|int;

    /**
     * Optional authorization check for the current actor within this tenant.
     */
    public function can(string $ability, mixed $subject = null): bool;
}
