<?php

namespace PagekitStudio\Laravel\Tests;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use RuntimeException;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockDefinition;
use PagekitStudio\Laravel\Blocks\BlockRegistry;
use PagekitStudio\Laravel\Blocks\Contracts\BlockSource;
use PagekitStudio\Laravel\Blocks\Sources\ConfigBlockSource;
use PagekitStudio\Laravel\Testing\TenantIsolationTest;

class BlockRegistryTest extends TestCase
{
    use TenantIsolationTest;

    public function test_merges_sources_filters_by_channel_and_isolates_tenant_cache_keys(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        $registry = new BlockRegistry(cache: $cache, strictCollisions: true);

        $registry->register(new ConfigBlockSource([
            BlockDefinition::section('hero')
                ->name('Hero')
                ->channels(['web'])
                ->accepts(['hero.badge'])
                ->setting(['id' => 'headline', 'type' => 'text', 'required' => true]),
            BlockDefinition::block('hero.badge')
                ->name('Badge')
                ->private()
                ->channels(['web']),
            BlockDefinition::section('email_header')
                ->name('Email Header')
                ->channels(['email']),
            BlockDefinition::platform('checkout')
                ->name('Checkout')
                ->channels(['web']),
        ]));

        $ctxA = new BlockContext(tenantId: 'tenant-a', themeVersionId: 'v1', channel: 'web');
        $ctxB = new BlockContext(tenantId: 'tenant-b', themeVersionId: 'v1', channel: 'web');
        $ctxEmail = new BlockContext(tenantId: 'tenant-a', themeVersionId: 'v1', channel: 'email');

        $this->assertTenantManifestsIsolated($registry, $ctxA, $ctxB);

        $webManifest = $registry->resolve($ctxA);
        $this->assertTrue($webManifest->has('section:hero'));
        $this->assertTrue($webManifest->has('hero.badge'));
        $this->assertTrue($webManifest->has('platform:checkout'));
        $this->assertFalse($webManifest->has('section:email_header'));
        $this->assertSame([], $webManifest->issues);

        $emailManifest = $registry->resolve($ctxEmail);
        $this->assertTrue($emailManifest->has('section:email_header'));
        $this->assertFalse($emailManifest->has('section:hero'));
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

        $ctx = new BlockContext(tenantId: 'tenant-1', channel: 'web');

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

        $manifest = $registry->resolve(new BlockContext(tenantId: 'tenant-1', channel: 'web'));

        $this->assertSame('Original Checkout', $manifest->find('platform:checkout')?->name);
        $codes = array_map(static fn ($issue): string => $issue->code, $manifest->issues);
        $this->assertContains('protected_platform_override', $codes);
        $this->assertContains('unmatched_accepts_pattern', $codes);
    }
}
