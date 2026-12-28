<?php

namespace PagekitStudio\Laravel\Cache;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use PagekitStudio\Contracts\CacheStore;

/**
 * Adapts a Laravel `CacheRepository` to the framework-free `CacheStore` contract.
 */
final class LaravelCacheStore implements CacheStore
{
    public function __construct(
        private readonly CacheRepository $repository,
    ) {}

    public function get(string $key): mixed
    {
        return $this->repository->get($key);
    }

    public function put(string $key, mixed $value, int $ttlSeconds): void
    {
        $this->repository->put($key, $value, $ttlSeconds);
    }

    public function forget(string $key): void
    {
        $this->repository->forget($key);
    }
}
