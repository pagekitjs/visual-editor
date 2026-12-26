<?php

namespace App\Studio;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use PagekitStudio\Laravel\Contracts\SectionRenderer;
use PagekitStudio\Laravel\Contracts\TenantContext;
use PagekitStudio\Laravel\Data\RenderedSectionPayload;
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Enums\DocumentChannel;
use PagekitStudio\Laravel\Enums\RenderMode;
use PagekitStudio\Laravel\Liquid\WebLiquidRenderer;
use PagekitStudio\Laravel\Themes\ThemePackageLoader;
use PagekitStudio\Laravel\Themes\ThemeTokenCssGenerator;

/**
 * Bridges `StudioController` preview & partial-section endpoints to `WebLiquidRenderer`.
 */
final class DemoSectionRenderer implements SectionRenderer
{
    public function __construct(
        private readonly WebLiquidRenderer $liquidRenderer,
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeTokenCssGenerator $tokenCssGenerator,
    ) {}

    public function renderPreviewDocument(TenantContext $tenant, string $documentId, string $cspNonce): string
    {
        $document = StudioDocument::query()->findOrFail($documentId);
        $request = $this->buildRenderRequest(
            tenant: $tenant,
            document: $document,
            mode: RenderMode::Editor,
            cspNonce: $cspNonce,
        );

        return $this->liquidRenderer->render($request)->html;
    }

    public function renderLiveDocument(TenantContext $tenant, StudioDocument $document): string
    {
        $request = $this->buildRenderRequest(
            tenant: $tenant,
            document: $document,
            mode: RenderMode::Live,
            contentOverride: $document->published_content ?? $document->draft_content,
        );

        return $this->liquidRenderer->render($request)->html;
    }

    public function renderSection(
        TenantContext $tenant,
        string $documentId,
        string $sectionId,
        ?array $contentOverride = null,
        ?array $settingsOverride = null,
        string $mode = 'editor',
    ): RenderedSectionPayload {
        $document = StudioDocument::query()->findOrFail($documentId);
        $renderMode = $mode === 'preview' ? RenderMode::Preview : RenderMode::Editor;

        $request = $this->buildRenderRequest(
            tenant: $tenant,
            document: $document,
            mode: $renderMode,
            contentOverride: $contentOverride,
            settingsOverride: $settingsOverride,
        );

        $rendered = $this->liquidRenderer->renderSection($request, $sectionId);

        return new RenderedSectionPayload(
            sectionId: $rendered->sectionId,
            type: $rendered->type,
            html: $rendered->html,
            css: $rendered->css,
        );
    }

    public function renderThemeTokensCss(
        TenantContext $tenant,
        string $documentId,
        array $settingsOverride,
    ): string {
        $themeDir = resource_path('themes/default');
        $package = $this->packageLoader->loadFromDirectory($themeDir);
        $saved = $this->savedSettings($tenant);

        return $this->tokenCssGenerator->generateRootCss(
            $package->settingsSchema,
            array_merge($saved, $settingsOverride),
        );
    }

    /**
     * @param  array<string, mixed>|null  $contentOverride
     * @param  array<string, mixed>|null  $settingsOverride
     */
    private function buildRenderRequest(
        TenantContext $tenant,
        StudioDocument $document,
        RenderMode $mode,
        ?string $cspNonce = null,
        ?array $contentOverride = null,
        ?array $settingsOverride = null,
    ): RenderRequest {
        $themeDir = resource_path('themes/default');
        $package = $this->packageLoader->loadFromDirectory($themeDir);
        $savedSettings = $this->savedSettings($tenant);

        return new RenderRequest(
            channel: DocumentChannel::tryFrom($document->channel) ?? DocumentChannel::Web,
            mode: $mode,
            themeId: 'default',
            themeVersion: (string) ($package->manifest['semver'] ?? '2.0.0'),
            themeDigest: $package->digest,
            themeFilesPath: $themeDir,
            themeSettingsSchema: $package->settingsSchema,
            document: $contentOverride ?? $document->draft_content,
            settings: $settingsOverride !== null ? array_merge($savedSettings, $settingsOverride) : $savedSettings,
            context: [
                'document_id' => $document->id,
                'title' => $document->title,
                'request_path' => "/pages/{$document->slug}",
                'workspace' => [
                    'id' => (string) $tenant->id(),
                    'name' => 'Pagekit Studio Demo',
                    'slug' => 'demo',
                    'currency' => 'USD',
                    'timezone' => 'UTC',
                ],
                'product' => [
                    'id' => 'prod-course-1',
                    'name' => 'Complete Visual Theme Course',
                    'slug' => 'visual-theme-course',
                    'description' => 'Master visual theme editing with Pagekit Studio.',
                    'price_cents' => 19900,
                    'currency' => 'USD',
                    'formatted_price' => '$199',
                    'checkout_url' => '/pages/checkout',
                ],
            ],
            cspNonce: $cspNonce,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function savedSettings(TenantContext $tenant): array
    {
        $record = StudioThemeSetting::query()->where('tenant_id', (string) $tenant->id())->first();

        return $record->settings ?? [];
    }
}
