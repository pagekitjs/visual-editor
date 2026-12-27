<?php

namespace PagekitStudio\Laravel\Support;

final class TenantCacheKey
{
    public static function make(string|int|null $tenantId, string $namespace, string $suffix): string
    {
        $raw = $tenantId === null ? 'default' : (string) $tenantId;
        $safeTenant = preg_replace('/[^a-zA-Z0-9_-]/', '_', $raw) ?? 'default';

        return "studio:{$namespace}:{$safeTenant}:{$suffix}";
    }

    public static function manifest(string|int|null $tenantId, string $fingerprintHash): string
    {
        return self::make($tenantId, 'manifest', $fingerprintHash);
    }
}
