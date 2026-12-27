<?php

namespace App\Http\Controllers;

use App\Models\StudioDocument;
use App\Models\StudioThemeSetting;
use App\Studio\DemoSectionRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Contracts\SectionSchemaRepository;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\StudioBootstrap;
use PagekitStudio\Themes\ThemePackageLoader;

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
            themeId: 'default',
            themeVersion: $themeVersion,
        ));

        $regions = $package->regions;

        if (is_array($savedSettings['regions'] ?? null)) {
            foreach ($savedSettings['regions'] as $regionId => $regionData) {
                if (is_string($regionId) && is_array($regionData)) {
                    $regions[$regionId] = $regionData;
                }
            }
        }

        $pagesList = StudioDocument::query()
            ->orderBy('title')
            ->get()
            ->map(static fn (StudioDocument $doc): array => [
                'id' => (string) $doc->id,
                'name' => $doc->title,
                'status' => $doc->status,
                'edit_url' => route('studio.editor', ['document' => $doc->id]),
            ])
            ->values()
            ->all();

        $bootstrap = new StudioBootstrap(
            page: [
                'id' => (string) $document->id,
                'name' => $document->title,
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
            regions: $regions,
            pages: $pagesList,
            pickers: [
                'menu' => [
                    ['id' => 'main-menu', 'value' => 'main-menu', 'label' => 'Main Navigation'],
                    ['id' => 'footer-company', 'value' => 'footer-company', 'label' => 'Footer — Company'],
                    ['id' => 'footer-support', 'value' => 'footer-support', 'label' => 'Footer — Support'],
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
