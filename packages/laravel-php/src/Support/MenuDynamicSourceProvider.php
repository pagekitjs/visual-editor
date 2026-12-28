<?php

namespace PagekitStudio\Support;

use PagekitStudio\Contracts\DynamicSourceProvider;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\DynamicSourceCategory;
use PagekitStudio\Data\DynamicSourceItem;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Rendering\HydrationContext;

/**
 * Default dynamic backend source provider for `menu` handles.
 *
 * Lists available menus from `RenderContextProvider::pickers()['menu']` and resolves
 * bound `menu:<handle>` references via `HydrationContext::resolveMenu()` (`MenuResolver`).
 */
final class MenuDynamicSourceProvider implements DynamicSourceProvider
{
    public function __construct(
        private readonly ?PageStore $pages = null,
        private readonly RenderContextProvider $contextProvider = new NullRenderContextProvider,
    ) {}

    public function category(): DynamicSourceCategory
    {
        return new DynamicSourceCategory(
            id: 'menu',
            label: 'Menus',
            kind: 'menu',
            icon: 'menu',
        );
    }

    public function list(TenantContext $tenant, string $query = ''): array
    {
        $pages = $this->pages?->list($tenant) ?? [];
        $referencePage = $pages[0] ?? null;

        if ($referencePage === null) {
            return [];
        }

        $pickers = $this->contextProvider->pickers($tenant, $referencePage);
        $menus = is_array($pickers['menu'] ?? null) ? $pickers['menu'] : [];
        $needle = strtolower(trim($query));
        $out = [];

        foreach ($menus as $entry) {
            $handle = is_string($entry['id'] ?? null)
                ? $entry['id']
                : (is_string($entry['value'] ?? null) ? $entry['value'] : '');

            if ($handle === '') {
                continue;
            }

            $label = is_string($entry['label'] ?? null) && $entry['label'] !== ''
                ? $entry['label']
                : ucwords(str_replace(['_', '-'], ' ', $handle));

            if ($needle !== '' && ! str_contains(strtolower($label), $needle) && ! str_contains(strtolower($handle), $needle)) {
                continue;
            }

            $out[] = new DynamicSourceItem(
                id: $handle,
                source: "menu:{$handle}",
                label: $label,
                category: 'menu',
                kind: 'menu',
                icon: is_string($entry['icon'] ?? null) ? $entry['icon'] : 'menu',
                description: is_string($entry['description'] ?? null) ? $entry['description'] : null,
                meta: is_array($entry['meta'] ?? null) ? $entry['meta'] : [],
            );
        }

        return $out;
    }

    public function resolve(string $id, HydrationContext $context): array
    {
        return DynamicSourceRegistry::menuItemsToList($context->resolveMenu($id)->links);
    }
}
