<?php

namespace PagekitStudio\Support;

use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\TenantLinkProvider;
use PagekitStudio\Data\LinkCategory;
use PagekitStudio\Data\LinkItem;
use PagekitStudio\Data\StoredPage;

/**
 * Default concrete implementation of `TenantLinkProvider`.
 *
 * Automatically exposes a tenant's pages from `PageStore` under the `pages` category
 * and mirrors any link-bearing categories supplied via `RenderContextProvider::pickers()`
 * (excluding `media` and `menu`) so host applications get a working categorized Link picker
 * with zero extra configuration.
 */
final class LinkProvider implements TenantLinkProvider
{
    /** @var array<string, string> */
    private const DEFAULT_LABELS = [
        'page' => 'Pages',
        'pages' => 'Pages',
        'collection' => 'Collections',
        'collections' => 'Collections',
        'product' => 'Products',
        'products' => 'Products',
        'blog' => 'Blogs',
        'blogs' => 'Blogs',
        'blog_post' => 'Blog posts',
        'blog_posts' => 'Blog posts',
        'post' => 'Blog posts',
        'posts' => 'Blog posts',
        'policy' => 'Policies',
        'policies' => 'Policies',
    ];

    /** @var array<string, string> */
    private const DEFAULT_ICONS = [
        'page' => 'page',
        'pages' => 'page',
        'collection' => 'collection',
        'collections' => 'collection',
        'product' => 'product',
        'products' => 'product',
        'blog' => 'blog',
        'blogs' => 'blog',
        'blog_post' => 'blog_post',
        'blog_posts' => 'blog_post',
        'post' => 'blog_post',
        'posts' => 'blog_post',
        'policy' => 'policy',
        'policies' => 'policy',
    ];

    public function __construct(
        private readonly ?PageStore $pages = null,
        private readonly RenderContextProvider $contextProvider = new NullRenderContextProvider,
    ) {}

    /**
     * @param  array<string, array<int, array<string, mixed>>>|null  $pickerOverrides  Effective bootstrap pickers when supplied by the caller.
     * @return list<LinkCategory>
     */
    public function categories(TenantContext $tenant, ?StoredPage $page = null, ?array $pickerOverrides = null): array
    {
        $categories = [];

        if ($this->pages !== null) {
            $pageItems = $this->pageLinks($tenant);
            $categories['pages'] = new LinkCategory(
                id: 'pages',
                label: 'Pages',
                icon: 'page',
                items: $pageItems,
            );
        }

        foreach ($this->pickerLinkCategories($tenant, $page, $pickerOverrides) as $category) {
            if ($pickerOverrides !== null || ! isset($categories[$category->id])) {
                $categories[$category->id] = $category;
            }
        }

        return array_values($categories);
    }

    public function links(TenantContext $tenant, string $category, string $query = '', ?StoredPage $page = null): array
    {
        $normalized = strtolower(trim($category));
        $needle = strtolower(trim($query));

        if ($normalized === 'pages' && $this->pages !== null) {
            $items = $this->pageLinks($tenant);
        } else {
            // Prefer an exact picker category (e.g. host-supplied `pickers['page']`) before falling back to the `page` alias.
            $exactPickerItems = $this->findPickerCategoryItems($tenant, $normalized, $page);

            if ($exactPickerItems !== null) {
                $items = $exactPickerItems;
            } elseif ($normalized === 'page' && $this->pages !== null) {
                $items = $this->pageLinks($tenant);
            } else {
                $items = [];
            }
        }

        if ($needle === '') {
            return $items;
        }

        return array_values(array_filter(
            $items,
            static fn (LinkItem $item): bool => str_contains(strtolower($item->label), $needle)
                || str_contains(strtolower($item->url), $needle),
        ));
    }

    /**
     * @return list<LinkItem>
     */
    private function pageLinks(TenantContext $tenant): array
    {
        if ($this->pages === null) {
            return [];
        }

        $out = [];

        foreach ($this->pages->list($tenant) as $page) {
            $url = $this->resolvePageUrl($page);

            if ($url === '') {
                continue;
            }

            $out[] = new LinkItem(
                id: $page->id,
                label: $page->title !== '' ? $page->title : $page->id,
                url: $url,
                category: 'pages',
                icon: 'page',
                meta: ['status' => $page->status],
            );
        }

        return $out;
    }

    private function resolvePageUrl(StoredPage $page): string
    {
        if (is_string($page->publicUrl) && trim($page->publicUrl) !== '') {
            return trim($page->publicUrl);
        }

        $slug = trim($page->slug !== '' ? $page->slug : $page->id, '/');

        return $slug !== '' ? '/'.$slug : '/';
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>|null  $rawPickers
     * @return list<LinkCategory>
     */
    private function pickerLinkCategories(TenantContext $tenant, ?StoredPage $page = null, ?array $rawPickers = null): array
    {
        if ($rawPickers === null) {
            $referencePage = $page ?? ($this->pages?->list($tenant)[0] ?? null);
            $rawPickers = $referencePage === null ? [] : $this->contextProvider->pickers($tenant, $referencePage);
        }

        $categories = [];

        foreach ($rawPickers as $kind => $entries) {
            $normalizedKind = strtolower(trim((string) $kind));

            if ($normalizedKind === '' || in_array($normalizedKind, ['media', 'menu', 'menus'], true)) {
                continue;
            }

            $items = [];

            foreach ($entries as $entry) {
                $url = is_string($entry['url'] ?? null)
                    ? $entry['url']
                    : (is_string($entry['value'] ?? null) ? $entry['value'] : '');

                if (trim($url) === '') {
                    continue;
                }

                $items[] = new LinkItem(
                    id: (string) ($entry['id'] ?? $url),
                    label: is_string($entry['label'] ?? null) && $entry['label'] !== '' ? $entry['label'] : $url,
                    url: $url,
                    category: $normalizedKind,
                    icon: is_string($entry['icon'] ?? null) ? $entry['icon'] : (self::DEFAULT_ICONS[$normalizedKind] ?? null),
                    meta: is_array($entry['meta'] ?? null) ? $entry['meta'] : [],
                );
            }

            if ($items === []) {
                continue;
            }

            $categories[] = new LinkCategory(
                id: $normalizedKind,
                label: self::DEFAULT_LABELS[$normalizedKind] ?? ucwords(str_replace(['_', '-'], ' ', $normalizedKind)),
                icon: self::DEFAULT_ICONS[$normalizedKind] ?? 'link',
                items: $items,
            );
        }

        return $categories;
    }

    /**
     * @return list<LinkItem>|null
     */
    private function findPickerCategoryItems(TenantContext $tenant, string $category, ?StoredPage $page = null): ?array
    {
        foreach ($this->pickerLinkCategories($tenant, $page) as $cat) {
            if ($cat->id === $category) {
                return $cat->items;
            }
        }

        return null;
    }
}
