<?php

namespace PagekitStudio\Contracts;

/**
 * Minimal framework-free cache contract used by `BlockRegistry` and runtime caches.
 */
interface CacheStore
{
    public function get(string $key): mixed;

    public function put(string $key, mixed $value, int $ttlSeconds): void;

    public function forget(string $key): void;
}
