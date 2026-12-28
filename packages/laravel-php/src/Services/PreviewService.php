<?php

namespace PagekitStudio\Services;

use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeResolver;
use PagekitStudio\Contracts\ThemeSettingsStore;
use PagekitStudio\Data\RenderedSectionPayload;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\StoredPage;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Support\NullRenderContextProvider;
use PagekitStudio\Themes\ThemePackageLoader;
use RuntimeException;

/**
 * Package-owned orchestration service that builds `RenderRequest` in ONE place
 * for preview frames, live public pages, partial section re-renders, and live theme styles.
 */
final class PreviewService
{
    public function __construct(
        private readonly PageStore $pages,
        private readonly ThemeSettingsStore $themeSettings,
        private readonly ThemeResolver $themes,
        private readonly WebLiquidRenderer $renderer,
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeStorage $storage,
        private readonly RenderContextProvider $contextProvider = new NullRenderContextProvider,
    ) {}

    public function renderPreviewPage(TenantContext $tenant, string $pageId, string $cspNonce): string
    {
        $page = $this->requirePage($tenant, $pageId);
        $request = $this->buildRequest($tenant, $page, RenderMode::Editor, cspNonce: $cspNonce);

        return $this->renderer->render($request)->html;
    }

    public function renderLivePage(TenantContext $tenant, string $pageId): string
    {
        $page = $this->requirePage($tenant, $pageId);
        $request = $this->buildRequest(
            tenant: $tenant,
            page: $page,
            mode: RenderMode::Live,
            contentOverride: $page->publishedContent ?? $page->draftContent,
        );

        return $this->renderer->render($request)->html;
    }

    /**
     * @param  array<string, mixed>|null  $contentOverride
     * @param  array<string, mixed>|null  $settingsOverride
     */
    public function renderSection(
        TenantContext $tenant,
        string $pageId,
        string $sectionId,
        ?array $contentOverride = null,
        ?array $settingsOverride = null,
        string $mode = 'editor',
    ): RenderedSectionPayload {
        $page = $this->requirePage($tenant, $pageId);
        $renderMode = $mode === 'preview' ? RenderMode::Preview : RenderMode::Editor;
        $request = $this->buildRequest(
            tenant: $tenant,
            page: $page,
            mode: $renderMode,
            contentOverride: $contentOverride,
            settingsOverride: $settingsOverride,
        );

        $rendered = $this->renderer->renderSection($request, $sectionId);

        return new RenderedSectionPayload(
            sectionId: $rendered->sectionId,
            type: $rendered->type,
            html: $rendered->html,
            css: $rendered->css,
            js: $rendered->scripts,
            styles: $rendered->styles,
        );
    }

    /**
     * @param  array<string, mixed>  $settingsOverride
     */
    public function renderThemeTokensCss(
        TenantContext $tenant,
        string $pageId,
        array $settingsOverride = [],
    ): string {
        $page = $this->requirePage($tenant, $pageId);
        $request = $this->buildRequest(
            tenant: $tenant,
            page: $page,
            mode: RenderMode::Editor,
            settingsOverride: $settingsOverride,
        );

        return $this->renderer->compileThemeStyles($request);
    }

    /**
     * @param  array<string, mixed>|null  $contentOverride
     * @param  array<string, mixed>|null  $settingsOverride
     */
    public function buildRequest(
        TenantContext $tenant,
        StoredPage $page,
        RenderMode $mode,
        ?string $cspNonce = null,
        ?array $contentOverride = null,
        ?array $settingsOverride = null,
    ): RenderRequest {
        $active = $this->themes->resolve($tenant, $page->id);
        $package = $this->packageLoader->loadFromLocator($active->filesPath, $this->storage);
        $savedSettings = $this->themeSettings->get($tenant);
        $mergedSettings = $settingsOverride !== null
            ? array_merge($savedSettings, $settingsOverride)
            : $savedSettings;

        $baseContext = [
            'document_id' => $page->id,
            'title' => $page->title,
            'request_path' => $page->publicUrl ?? '/'.ltrim($page->slug, '/'),
        ];

        return new RenderRequest(
            mode: $mode,
            themeId: $active->themeId,
            themeVersion: $active->version,
            themeDigest: $active->digest ?? $package->digest,
            themeFilesPath: $active->filesPath,
            themeSettingsSchema: $package->settingsSchema,
            page: $contentOverride ?? $page->draftContent,
            settings: $mergedSettings,
            context: array_merge($baseContext, $this->contextProvider->context($tenant, $page)),
            cspNonce: $cspNonce,
            tenant: $tenant,
        );
    }

    private function requirePage(TenantContext $tenant, string $pageId): StoredPage
    {
        $page = $this->pages->find($tenant, $pageId);

        if ($page === null) {
            throw new RuntimeException("Page '{$pageId}' not found.");
        }

        return $page;
    }
}
