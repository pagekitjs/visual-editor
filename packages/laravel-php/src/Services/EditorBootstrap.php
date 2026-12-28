<?php

namespace PagekitStudio\Services;

use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\TenantLinkProvider;
use PagekitStudio\Contracts\ThemeResolver;
use PagekitStudio\Contracts\ThemeSettingsStore;
use PagekitStudio\Data\DynamicSourceCategory;
use PagekitStudio\Data\LinkCategory;
use PagekitStudio\Data\StoredPage;
use PagekitStudio\Data\StudioBootstrap;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Support\LinkProvider;
use PagekitStudio\Support\NullRenderContextProvider;
use PagekitStudio\Support\StudioOptions;
use PagekitStudio\Themes\ThemePackageLoader;
use RuntimeException;

/**
 * Builds the slim `StudioBootstrap` payload for opening the visual editor on any page.
 *
 * Omits duplicated `theme.sections` whenever a resolved `BlockManifest` is present
 * (Vue consumes `manifestToSectionIndex(manifest)` directly), keeping the bootstrap
 * payload well under the 150 KB performance budget.
 */
final class EditorBootstrap
{
    public function __construct(
        private readonly PageStore $pages,
        private readonly ThemeSettingsStore $themeSettings,
        private readonly ThemeResolver $themes,
        private readonly BlockRegistry $blockRegistry,
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeStorage $storage,
        private readonly StudioOptions $options = new StudioOptions,
        private readonly RenderContextProvider $contextProvider = new NullRenderContextProvider,
        private readonly ?TenantLinkProvider $linkProvider = null,
        private readonly DynamicSourceRegistry $dynamicSources = new DynamicSourceRegistry,
    ) {}

    /**
     * Build the complete `StudioBootstrap` for `$pageId`.
     *
     * @param  array{
     *     endpoints?: array<string, string|null>,
     *     themePresets?: array<int, array<string, mixed>>,
     *     pickers?: array<string, array<int, array<string, mixed>>>,
     *     linkCategories?: array<int, array<string, mixed>>,
     *     dynamicSourceCategories?: array<int, array<string, mixed>>,
     *     config?: array<string, mixed>,
     * }  $overrides
     */
    public function forPage(TenantContext $tenant, string $pageId, array $overrides = []): StudioBootstrap
    {
        $page = $this->pages->find($tenant, $pageId);

        if ($page === null) {
            throw new RuntimeException("Page '{$pageId}' not found.");
        }

        $active = $this->themes->resolve($tenant, $pageId);
        $package = $this->packageLoader->loadFromLocator($active->filesPath, $this->storage);
        $savedSettings = $this->themeSettings->get($tenant);

        $manifest = $this->blockRegistry->resolve(new BlockContext(
            tenantId: $tenant->id(),
            themeId: $active->themeId,
            themeVersion: $active->version,
        ));

        $regions = $package->regions;

        if (is_array($savedSettings['regions'] ?? null)) {
            foreach ($savedSettings['regions'] as $regionId => $regionData) {
                if (is_string($regionId) && is_array($regionData)) {
                    $regions[$regionId] = $regionData;
                }
            }
        }

        $pagesList = array_map(
            static fn (StoredPage $item): array => [
                'id' => $item->id,
                'name' => $item->title,
                'status' => $item->status,
                'edit_url' => $item->editUrl,
            ],
            $this->pages->list($tenant),
        );

        $pickers = $overrides['pickers'] ?? $this->contextProvider->pickers($tenant, $page);
        $resolvedLinkProvider = $this->linkProvider ?? new LinkProvider($this->pages, $this->contextProvider);
        $linkCategories = $overrides['linkCategories'] ?? array_map(
            static fn (LinkCategory $category): array => $category->toArray(),
            $resolvedLinkProvider instanceof LinkProvider
                ? $resolvedLinkProvider->categories($tenant, $page, $overrides['pickers'] ?? null)
                : $resolvedLinkProvider->categories($tenant, $page),
        );
        $dynamicSourceCategories = $overrides['dynamicSourceCategories'] ?? array_map(
            static fn (DynamicSourceCategory $category): array => $category->toArray(),
            $this->dynamicSources->categories(),
        );
        $endpoints = array_merge(['baseUrl' => $this->options->apiBaseUrl], $overrides['endpoints'] ?? []);
        $config = array_merge([
            'hashPrefix' => $this->options->hashPrefix,
            'eventPrefix' => $this->options->eventPrefix,
            'themeTokensStyleId' => $this->options->themeTokensStyleId,
        ], $overrides['config'] ?? []);

        return new StudioBootstrap(
            page: [
                'id' => $page->id,
                'name' => $page->title,
                'status' => $page->status,
                'version_number' => $page->version,
                'content' => $page->draftContent,
                'public_url' => $page->publicUrl,
            ],
            theme: [
                'id' => $active->themeId,
                'version_id' => $active->version,
                'semver' => $active->version,
                'digest' => $active->digest ?? $package->digest,
                'settings_schema' => $package->settingsSchema,
                'settings_values' => $savedSettings,
            ],
            manifest: $manifest,
            themePresets: $overrides['themePresets'] ?? [],
            regions: $regions,
            pages: $pagesList,
            pickers: $pickers,
            endpoints: $endpoints,
            config: $config,
            linkCategories: $linkCategories,
            dynamicSourceCategories: $dynamicSourceCategories,
        );
    }
}
