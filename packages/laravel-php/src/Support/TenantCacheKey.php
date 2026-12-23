<?php

namespace PagekitStudio\Laravel\Support;

final class TenantCacheKey
{
    public static function make(string|int $tenantId, string $namespace, string $suffix): string
    {
        $safeTenant = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $tenantId) ?? 'default';

        return "studio:{$namespace}:{$safeTenant}:{$suffix}";
    }

    public static function manifest(string|int $tenantId, string $channel, string $fingerprintHash): string
    {
        return self::make($tenantId, 'manifest', "{$channel}:{$fingerprintHash}");
    }
}
