<?php

namespace PagekitStudio\Rendering;

use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Liquid\Drops\MenuDrop;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Themes\TokenNamespace;

/**
 * Context supplied to `SettingType::hydrate()` so each setting type converts
 * its raw value into a sanitized runtime value or Liquid Drop without type
 * branching in the rendering pipeline.
 */
final class HydrationContext
{
    /** @var array<string, MenuDrop> */
    private array $menuCache = [];

    /**
     * Tenant owning the page being rendered (propagated from `RenderRequest::$tenant` when omitted).
     */
    public readonly ?TenantContext $tenant;

    /**
     * @param  array<string, string>  $palette
     */
    public function __construct(
        public readonly array $palette,
        public readonly TokenNamespace $tokens,
        public readonly string $requestPath,
        public readonly RenderRequest $request,
        public readonly RichTextSanitizer $richTextSanitizer,
        private readonly ?MenuResolver $menuResolver = null,
        private readonly DynamicSourceRegistry $dynamicSources = new DynamicSourceRegistry,
        ?TenantContext $tenant = null,
    ) {
        $this->tenant = $tenant ?? $request->tenant;
    }

    public function resolveMenu(string $handle): MenuDrop
    {
        if (isset($this->menuCache[$handle])) {
            return $this->menuCache[$handle];
        }

        if ($handle === '' || $this->menuResolver === null) {
            return $this->menuCache[$handle] = MenuDrop::empty($handle);
        }

        $resolved = $this->menuResolver->resolve([$handle], $this->requestPath);

        foreach ($resolved as $key => $menu) {
            $this->menuCache[$key] = $menu;
        }

        return $this->menuCache[$handle] ??= MenuDrop::empty($handle);
    }

    /**
     * Resolve a `<category>:<id>` dynamic list source reference into normalized items.
     *
     * @return list<array<string, mixed>>
     */
    public function resolveDynamicSource(string $sourceRef): array
    {
        return $this->dynamicSources->resolveReference($sourceRef, $this);
    }
}
