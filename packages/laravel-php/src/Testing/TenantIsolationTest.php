<?php

namespace PagekitStudio\Laravel\Testing;

use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockRegistry;

/**
 * Reusable PHPUnit trait for host applications to assert that two tenants
 * never share manifest cache keys or leak tenant-specific blocks.
 */
trait TenantIsolationTest
{
    protected function assertTenantManifestsIsolated(
        BlockRegistry $registry,
        BlockContext $tenantAContext,
        BlockContext $tenantBContext,
    ): void {
        $keyA = $registry->cacheKey($tenantAContext);
        $keyB = $registry->cacheKey($tenantBContext);

        $this->assertNotSame(
            $keyA,
            $keyB,
            'Tenant A and Tenant B must never share a manifest cache key.',
        );

        $this->assertStringContainsString((string) $tenantAContext->tenantId, $keyA);
        $this->assertStringContainsString((string) $tenantBContext->tenantId, $keyB);
    }
}
