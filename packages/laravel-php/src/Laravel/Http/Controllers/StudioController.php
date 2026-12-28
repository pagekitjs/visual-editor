<?php

namespace PagekitStudio\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\TenantLinkProvider;
use PagekitStudio\Contracts\ThemeResolver;
use PagekitStudio\Contracts\ThemeSettingsStore;
use PagekitStudio\Data\DynamicSourceCategory;
use PagekitStudio\Data\DynamicSourceItem;
use PagekitStudio\Data\LinkCategory;
use PagekitStudio\Data\LinkItem;
use PagekitStudio\Data\StoredPage;
use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Enums\ValidationMode;
use PagekitStudio\Exceptions\PageValidationException;
use PagekitStudio\Laravel\Http\PreviewFrameResponseBuilder;
use PagekitStudio\Laravel\Http\SectionEffectsResponseBuilder;
use PagekitStudio\Pages\PageSanitizer;
use PagekitStudio\Pages\PageSchema;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Services\PageService;
use PagekitStudio\Services\PreviewService;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Support\StudioOptions;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;

class StudioController extends Controller
{
    public function __construct(
        private readonly PreviewFrameResponseBuilder $previewBuilder,
        private readonly SectionEffectsResponseBuilder $effectsBuilder,
    ) {}

    public function manifest(
        Request $request,
        TenantContext $tenant,
        PageService $pages,
        BlockRegistry $registry,
        string $pageId,
    ): JsonResponse|Response {
        $context = $pages->resolveBlockContext($tenant, $pageId);
        $manifest = $registry->resolve($context);
        $etag = '"'.$manifest->digest.'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, must-revalidate',
            ]);
        }

        return response()->json(['data' => $manifest->toArray()], 200, [
            'ETag' => $etag,
            'Cache-Control' => 'private, must-revalidate',
        ]);
    }

    public function previewFrame(
        TenantContext $tenant,
        PreviewService $preview,
        string $pageId,
    ): Response {
        $nonce = $this->previewBuilder->generateNonce();
        $html = $preview->renderPreviewPage($tenant, $pageId, $nonce);

        return $this->previewBuilder->build($html, $nonce);
    }

    public function renderSections(
        Request $request,
        TenantContext $tenant,
        PreviewService $preview,
        string $pageId,
    ): JsonResponse {
        $validated = $request->validate([
            'section_ids' => ['sometimes', 'array', 'max:25'],
            'section_ids.*' => ['string', 'max:64'],
            'content' => ['sometimes', 'nullable', 'array'],
            'regions' => ['sometimes', 'nullable', 'array'],
            'base_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'settings' => ['sometimes', 'nullable', 'array'],
            'mode' => ['sometimes', 'in:editor,preview'],
        ]);

        /** @var array<int, string> $sectionIds */
        $sectionIds = $validated['section_ids'] ?? [];
        $contentOverride = is_array($validated['content'] ?? null) ? $validated['content'] : null;
        $settingsOverride = is_array($validated['settings'] ?? null) ? $validated['settings'] : null;

        if (is_array($validated['regions'] ?? null)) {
            $settingsOverride = array_merge($settingsOverride ?? [], [
                'regions' => $validated['regions'],
            ]);
        }

        $mode = is_string($validated['mode'] ?? null) ? $validated['mode'] : 'editor';
        $rendered = [];

        foreach (array_values(array_unique($sectionIds)) as $sectionId) {
            $rendered[] = $preview->renderSection(
                tenant: $tenant,
                pageId: $pageId,
                sectionId: $sectionId,
                contentOverride: $contentOverride,
                settingsOverride: $settingsOverride,
                mode: $mode,
            );
        }

        $themeTokensCss = $settingsOverride !== null
            ? $preview->renderThemeTokensCss($tenant, $pageId, $settingsOverride)
            : null;

        return $this->effectsBuilder->build($rendered, $themeTokensCss);
    }

    public function state(
        TenantContext $tenant,
        PageService $pages,
        string $pageId,
    ): JsonResponse {
        return response()->json([
            'data' => $pages->state($tenant, $pageId),
        ]);
    }

    public function applyOps(
        Request $request,
        TenantContext $tenant,
        PageService $pages,
        string $pageId,
    ): JsonResponse {
        $validated = $request->validate([
            'base_version' => ['required', 'integer', 'min:1'],
            'ops' => ['required', 'array', 'min:1'],
        ]);

        $result = $pages->applyOps(
            tenant: $tenant,
            pageId: $pageId,
            baseVersion: (int) $validated['base_version'],
            ops: $validated['ops'],
        );

        return response()->json($result['body'], $result['status']);
    }

    public function publish(
        TenantContext $tenant,
        PageService $pages,
        string $pageId,
    ): JsonResponse {
        try {
            return response()->json($pages->publish($tenant, $pageId));
        } catch (PageValidationException $e) {
            return response()->json([
                'message' => 'Page validation failed before publish.',
                'issues' => array_map(
                    static fn (ValidationIssue $issue): array => $issue->toArray(),
                    $e->issues,
                ),
            ], 422);
        }
    }

    public function updateThemeSettings(
        Request $request,
        TenantContext $tenant,
        ThemeSettingsStore $themeSettings,
        PageSanitizer $sanitizer,
        PageValidator $validator,
        ThemeResolver $themes,
        ThemePackageLoader $packageLoader,
        ThemeCompiler $compiler,
        ThemeStorage $storage,
        StudioOptions $options,
    ): JsonResponse {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
        ]);

        /** @var array<string, mixed> $settings */
        $settings = $validated['settings'];

        if (is_array($settings['regions'] ?? null)) {
            [$sectionSchemas, $blockSchemas] = $this->resolveRegionSchemas($tenant, $themes, $packageLoader, $compiler, $storage);
            $mode = $options->draftValidationMode;
            $sanitizedRegions = [];

            foreach ($settings['regions'] as $regionId => $regionData) {
                if (! is_string($regionId) || ! is_array($regionData)) {
                    continue;
                }

                $regionPagePayload = [
                    'schema_version' => PageSchema::VERSION,
                    'layout' => 'region',
                    'sections' => is_array($regionData['sections'] ?? null) ? $regionData['sections'] : [],
                    'order' => is_array($regionData['order'] ?? null) ? $regionData['order'] : [],
                ];

                if ($mode === ValidationMode::Sanitize) {
                    $result = $sanitizer->sanitize($regionPagePayload, $sectionSchemas, $blockSchemas);
                    $regionData['sections'] = $result['content']['sections'];
                    $regionData['order'] = $result['content']['order'];
                } elseif ($mode === ValidationMode::Draft || $mode === ValidationMode::Strict) {
                    $check = $validator->check($regionPagePayload, $sectionSchemas, $blockSchemas, $mode);

                    if ($check->fails()) {
                        return response()->json([
                            'message' => "Region '{$regionId}' validation failed.",
                            'issues' => $check->errorsToArray(),
                        ], 422);
                    }
                }

                $sanitizedRegions[$regionId] = $regionData;
            }

            $settings['regions'] = $sanitizedRegions;
        }

        return response()->json([
            'settings' => $themeSettings->put($tenant, $settings),
        ]);
    }

    /**
     * Return link categories or refreshed items for a specific category, scoped to `$tenant` (and optional `page_id`).
     */
    public function links(
        Request $request,
        TenantContext $tenant,
        TenantLinkProvider $linkProvider,
    ): JsonResponse {
        $validated = $request->validate([
            'category' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'page_id' => ['sometimes', 'nullable', 'string', 'max:128'],
            'page' => ['sometimes', 'nullable', 'string', 'max:128'],
        ]);

        $category = is_string($validated['category'] ?? null) ? trim($validated['category']) : '';
        $query = is_string($validated['q'] ?? null) ? trim($validated['q']) : '';
        $pageId = is_string($validated['page_id'] ?? null) && trim($validated['page_id']) !== ''
            ? trim($validated['page_id'])
            : (is_string($validated['page'] ?? null) ? trim($validated['page']) : '');
        $resolvedPage = $this->resolveOptionalPage($tenant, $pageId);

        if ($category !== '') {
            $items = array_map(
                static fn (LinkItem $item): array => $item->toArray(),
                $linkProvider->links($tenant, $category, $query, $resolvedPage),
            );

            return response()->json([
                'category' => $category,
                'items' => $items,
            ]);
        }

        $categories = array_map(
            static fn (LinkCategory $cat): array => $cat->toArray(),
            $linkProvider->categories($tenant, $resolvedPage),
        );

        return response()->json([
            'categories' => $categories,
        ]);
    }

    /**
     * Return registered dynamic backend data source categories or items for `list` fields.
     */
    public function dynamicSources(
        Request $request,
        TenantContext $tenant,
        DynamicSourceRegistry $dynamicSources,
    ): JsonResponse {
        $validated = $request->validate([
            'category' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'kind' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $category = is_string($validated['category'] ?? null) ? trim($validated['category']) : '';
        $kind = is_string($validated['kind'] ?? null) && trim($validated['kind']) !== '' ? trim($validated['kind']) : null;
        $query = is_string($validated['q'] ?? null) ? trim($validated['q']) : '';

        if ($category !== '' || $query !== '') {
            $items = array_map(
                static fn (DynamicSourceItem $item): array => $item->toArray(),
                $dynamicSources->list($tenant, $category, $kind, $query),
            );

            return response()->json([
                'category' => $category !== '' ? $category : null,
                'items' => $items,
            ]);
        }

        $categories = array_map(
            static fn (DynamicSourceCategory $cat): array => $cat->toArray(),
            $dynamicSources->categories($kind),
        );

        return response()->json([
            'categories' => $categories,
        ]);
    }

    private function resolveOptionalPage(TenantContext $tenant, string $pageId): ?StoredPage
    {
        if ($pageId === '' || ! app()->bound(PageStore::class)) {
            return null;
        }

        /** @var PageStore $pageStore */
        $pageStore = app(PageStore::class);

        return $pageStore->find($tenant, $pageId);
    }

    /**
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>}
     */
    private function resolveRegionSchemas(
        TenantContext $tenant,
        ThemeResolver $themes,
        ThemePackageLoader $packageLoader,
        ThemeCompiler $compiler,
        ThemeStorage $storage,
    ): array {
        try {
            $active = $themes->resolve($tenant, null);
            $package = $packageLoader->loadFromLocator($active->filesPath, $storage);
            $compiled = $compiler->compile($package);

            return [$compiled->sectionSchemas(), $compiled->blockSchemas()];
        } catch (\Throwable) {
            return [[], []];
        }
    }
}
