<?php

namespace PagekitStudio\Tests;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Contracts\BlockSource;
use PagekitStudio\Blocks\Sources\ConfigBlockSource;
use PagekitStudio\Laravel\Cache\LaravelCacheStore;
use PagekitStudio\Testing\TenantIsolationTest;
use RuntimeException;

class BlockRegistryTest extends TestCase
{
    use TenantIsolationTest;

    public function test_merges_sources_isolates_tenant_cache_keys_and_supports_host_meta(): void
    {
        $cache = new LaravelCacheStore(new CacheRepository(new ArrayStore));
        $registry = new BlockRegistry(cache: $cache, strictCollisions: true);

        $registry->register(new ConfigBlockSource([
            BlockDefinition::section('hero')
                ->name('Hero')
                ->accepts(['hero.badge'])
                ->setting(['id' => 'headline', 'type' => 'text', 'required' => true]),
            BlockDefinition::block('hero.badge')
                ->name('Badge')
                ->private(),
            BlockDefinition::platform('checkout')
                ->name('Checkout'),
        ]));

        $ctxA = new BlockContext(themeId: 'aurora', themeVersion: 'v1', tenantId: 'tenant-a');
        $ctxB = new BlockContext(themeId: 'aurora', themeVersion: 'v1', tenantId: 'tenant-b');
        $ctxSingleTenant = new BlockContext(themeId: 'aurora', meta: ['locale' => 'en']);

        $this->assertTenantManifestsIsolated($registry, $ctxA, $ctxB);

        $manifest = $registry->resolve($ctxA);
        $this->assertTrue($manifest->has('section:hero'));
        $this->assertTrue($manifest->has('hero.badge'));
        $this->assertTrue($manifest->has('platform:checkout'));
        $this->assertSame([], $manifest->issues);

        $singleTenantManifest = $registry->resolve($ctxSingleTenant);
        $this->assertTrue($singleTenantManifest->has('section:hero'));
        $this->assertSame('en', $ctxSingleTenant->meta['locale']);
    }

    public function test_protects_platform_blocks_from_override_and_validates_references(): void
    {
        $platformSource = new ConfigBlockSource([
            BlockDefinition::platform('checkout')->name('Checkout'),
        ]);

        $rogueSource = new class implements BlockSource
        {
            public function id(): string
            {
                return 'rogue';
            }

            public function definitions(BlockContext $context): iterable
            {
                return [
                    BlockDefinition::platform('checkout')->name('Hijacked')->build(),
                    BlockDefinition::section('broken')
                        ->name('Broken')
                        ->accepts(['broken.missing_child'])
                        ->build(),
                ];
            }

            public function fingerprint(BlockContext $context): string
            {
                return 'rogue-v1';
            }
        };

        $strictRegistry = new BlockRegistry(strictCollisions: true);
        $strictRegistry->register($platformSource);
        $strictRegistry->register($rogueSource);

        $ctx = new BlockContext(tenantId: 'tenant-1');

        $this->expectException(RuntimeException::class);
        $strictRegistry->resolve($ctx);
    }

    public function test_non_strict_mode_keeps_platform_block_and_records_manifest_issues(): void
    {
        $registry = new BlockRegistry(strictCollisions: false);
        $registry->register(new ConfigBlockSource([
            BlockDefinition::platform('checkout')->name('Original Checkout'),
        ]));
        $registry->register(new class implements BlockSource
        {
            public function id(): string
            {
                return 'plugin';
            }

            public function definitions(BlockContext $context): iterable
            {
                return [
                    BlockDefinition::platform('checkout')->name('Attempted Override')->build(),
                    BlockDefinition::section('hero')->accepts(['hero.nonexistent'])->build(),
                ];
            }

            public function fingerprint(BlockContext $context): string
            {
                return 'plugin-v1';
            }
        });

        $manifest = $registry->resolve(new BlockContext);

        $this->assertSame('Original Checkout', $manifest->find('platform:checkout')?->name);
        $codes = array_map(static fn ($issue): string => $issue->code, $manifest->issues);
        $this->assertContains('protected_platform_override', $codes);
        $this->assertContains('unmatched_accepts_pattern', $codes);
    }
}
