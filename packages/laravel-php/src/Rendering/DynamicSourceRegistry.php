<?php

namespace PagekitStudio\Rendering;

use Closure;
use PagekitStudio\Contracts\DynamicSourceProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\DynamicSourceCategory;
use PagekitStudio\Data\DynamicSourceItem;
use PagekitStudio\Liquid\Drops\MenuItemDrop;

/**
 * Registry of dynamic backend data providers bindable to `list` settings.
 *
 * Powers both the editor's `GET {prefix}/dynamic-sources` discovery endpoint
 * and server-side hydration of `{ "$source": "<category>:<id>" }` values during Liquid rendering.
 */
final class DynamicSourceRegistry
{
    /** @var array<string, DynamicSourceProvider> */
    private array $providers = [];

    public function register(DynamicSourceProvider $provider): void
    {
        $category = $provider->category();
        $this->providers[$category->id] = $provider;
    }

    /**
     * Convenience closure-based registration for a dynamic list source category.
     *
     * @param  Closure(TenantContext, string): list<DynamicSourceItem>  $list
     * @param  Closure(string, HydrationContext): list<array<string, mixed>>  $resolve
     */
    public function define(
        string $id,
        string $label,
        Closure $list,
        Closure $resolve,
        ?string $kind = null,
        ?string $icon = null,
    ): void {
        $category = new DynamicSourceCategory(id: $id, label: $label, kind: $kind, icon: $icon);

        $this->register(new class($category, $list, $resolve) implements DynamicSourceProvider
        {
            /**
             * @param  Closure(TenantContext, string): list<DynamicSourceItem>  $listFn
             * @param  Closure(string, HydrationContext): list<array<string, mixed>>  $resolveFn
             */
            public function __construct(
                private readonly DynamicSourceCategory $categoryMeta,
                private readonly Closure $listFn,
                private readonly Closure $resolveFn,
            ) {}

            public function category(): DynamicSourceCategory
            {
                return $this->categoryMeta;
            }

            public function list(TenantContext $tenant, string $query = ''): array
            {
                return ($this->listFn)($tenant, $query);
            }

            public function resolve(string $id, HydrationContext $context): array
            {
                return ($this->resolveFn)($id, $context);
            }
        });
    }

    public function has(string $category): bool
    {
        return isset($this->providers[$category]);
    }

    /**
     * Return registered categories, optionally filtered by `kind` and/or explicit category IDs.
     *
     * @param  list<string>|null  $onlyCategories
     * @return list<DynamicSourceCategory>
     */
    public function categories(?string $kind = null, ?array $onlyCategories = null): array
    {
        $out = [];

        foreach ($this->providers as $id => $provider) {
            $meta = $provider->category();

            if (! $this->matchesKind($meta, $kind)) {
                continue;
            }

            if ($onlyCategories !== null && $onlyCategories !== [] && ! in_array($id, $onlyCategories, true)) {
                continue;
            }

            $out[] = $meta;
        }

        return $out;
    }

    /**
     * List selectable dynamic sources for a category (or across all matching categories when empty).
     *
     * @return list<DynamicSourceItem>
     */
    public function list(
        TenantContext $tenant,
        string $category = '',
        ?string $kind = null,
        string $query = '',
    ): array {
        if ($category !== '') {
            $provider = $this->providers[$category] ?? null;

            return $provider !== null && $this->matchesKind($provider->category(), $kind)
                ? $provider->list($tenant, $query)
                : [];
        }

        $items = [];

        foreach ($this->categories($kind) as $meta) {
            $provider = $this->providers[$meta->id] ?? null;

            if ($provider !== null) {
                foreach ($provider->list($tenant, $query) as $item) {
                    $items[] = $item;
                }
            }
        }

        return $items;
    }

    private function matchesKind(DynamicSourceCategory $category, ?string $kind): bool
    {
        return $kind === null || $kind === '' || $category->kind === null || $category->kind === $kind;
    }

    /**
     * Resolve a `<category>:<id>` reference into normalized list items during Liquid hydration.
     *
     * @return list<array<string, mixed>>
     */
    public function resolveReference(string $sourceRef, HydrationContext $context): array
    {
        if (! str_contains($sourceRef, ':')) {
            return [];
        }

        [$category, $id] = explode(':', $sourceRef, 2);

        if ($category === '' || $id === '') {
            return [];
        }

        if (isset($this->providers[$category])) {
            return $this->providers[$category]->resolve($id, $context);
        }

        // Built-in fallback for `menu:<handle>` even when no provider was registered manually
        if ($category === 'menu') {
            return self::menuItemsToList($context->resolveMenu($id)->links);
        }

        return [];
    }

    /**
     * Convert `MenuItemDrop` objects into template-friendly list item maps exposing both `label` and `title`.
     *
     * @param  list<MenuItemDrop>  $links
     * @return list<array<string, mixed>>
     */
    public static function menuItemsToList(array $links): array
    {
        return array_map(
            static fn ($item): array => [
                'label' => $item->title,
                'title' => $item->title,
                'url' => $item->url,
                'type' => $item->type,
                'current' => $item->current,
                'active' => $item->active,
                'child_current' => $item->child_current,
                'new_tab' => $item->new_tab,
                'level' => $item->level,
                'handle' => $item->handle,
                'links' => self::menuItemsToList($item->links),
            ],
            $links,
        );
    }
}
