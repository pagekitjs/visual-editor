<?php

namespace App\Http\Controllers;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use App\Studio\DemoSectionRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockRegistry;
use PagekitStudio\Laravel\Contracts\SectionSchemaRepository;
use PagekitStudio\Laravel\Contracts\TenantContext;
use PagekitStudio\Laravel\Data\StudioBootstrap;
use PagekitStudio\Laravel\Themes\ThemePackageLoader;

class StudioPageController extends Controller
{
    public function index(): RedirectResponse
    {
        $first = StudioDocument::query()->orderBy('id')->firstOrFail();

        return redirect()->route('studio.editor', ['document' => $first->id]);
    }

    public function show(
        StudioDocument $document,
        TenantContext $tenant,
        ThemePackageLoader $packageLoader,
        SectionSchemaRepository $sectionSchemas,
        BlockRegistry $blockRegistry,
    ): InertiaResponse {
        $themeDir = resource_path('themes/default');
        $package = $packageLoader->loadFromDirectory($themeDir);
        $themeVersion = (string) ($package->manifest['semver'] ?? '2.0.0');
        $themeSetting = StudioThemeSetting::query()->where('tenant_id', (string) $tenant->id())->first();
        $savedSettings = $themeSetting->settings ?? [];

        $manifest = $blockRegistry->resolve(new BlockContext(
            tenantId: $tenant->id(),
            themeVersionId: $themeVersion,
            channel: $document->channel,
            documentKind: $document->kind,
            themeId: 'default',
        ));

        $chromeSections = [];

        foreach (['header', 'footer'] as $chromeKey) {
            $chromePayload = $savedSettings["{$chromeKey}_section"] ?? null;

            if (is_array($chromePayload)) {
                $chromeSections[$chromeKey] = array_merge(
                    ['type' => $chromeKey],
                    $chromePayload,
                );
            }
        }

        $documentsList = StudioDocument::query()
            ->orderBy('title')
            ->get()
            ->map(static fn (StudioDocument $doc): array => [
                'id' => $doc->id,
                'name' => $doc->title,
                'kind' => $doc->kind,
                'status' => $doc->status,
                'url' => route('studio.editor', ['document' => $doc->id]),
            ])
            ->values()
            ->all();

        $bootstrap = new StudioBootstrap(
            document: [
                'id' => $document->id,
                'name' => $document->title,
                'kind' => $document->kind,
                'channel' => $document->channel,
                'status' => $document->status,
                'version_number' => $document->version,
                'content' => $document->draft_content,
                'public_url' => route('studio.public-page', ['document' => $document->slug]),
            ],
            theme: [
                'id' => 'default',
                'version_id' => $themeVersion,
                'semver' => $themeVersion,
                'digest' => $package->digest,
                'sections' => $sectionSchemas->forThemeVersion($themeVersion),
                'settings_schema' => $package->settingsSchema,
                'settings_values' => $savedSettings,
            ],
            manifest: $manifest,
            chromeSections: $chromeSections,
            documents: $documentsList,
            pickers: [
                'link_list' => [
                    ['value' => 'main', 'label' => 'Main Navigation'],
                    ['value' => 'footer', 'label' => 'Footer Links'],
                ],
            ],
            endpoints: [
                'baseUrl' => '/studio/api',
            ],
        );

        return Inertia::render('Studio/Editor', [
            'studio' => $bootstrap->toArray(),
        ]);
    }

    public function publicPreview(
        StudioDocument $document,
        TenantContext $tenant,
        DemoSectionRenderer $renderer,
    ): Response {
        $html = $renderer->renderLiveDocument($tenant, $document);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
