<?php

namespace PagekitStudio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Contracts\PageRepository;
use PagekitStudio\Contracts\SectionRenderer;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeSettingsRepository;
use PagekitStudio\Services\PreviewFrameResponseBuilder;
use PagekitStudio\Services\SectionEffectsResponseBuilder;

class StudioController extends Controller
{
    public function __construct(
        private readonly PreviewFrameResponseBuilder $previewBuilder,
        private readonly SectionEffectsResponseBuilder $effectsBuilder,
    ) {}

    public function manifest(
        Request $request,
        TenantContext $tenant,
        PageRepository $pages,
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
        SectionRenderer $renderer,
        string $pageId,
    ): Response {
        $nonce = $this->previewBuilder->generateNonce();
        $html = $renderer->renderPreviewPage($tenant, $pageId, $nonce);

        return $this->previewBuilder->build($html, $nonce);
    }

    public function renderSections(
        Request $request,
        TenantContext $tenant,
        SectionRenderer $renderer,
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
            $payload = $renderer->renderSection(
                tenant: $tenant,
                pageId: $pageId,
                sectionId: $sectionId,
                contentOverride: $contentOverride,
                settingsOverride: $settingsOverride,
                mode: $mode,
            );

            if ($payload !== null) {
                $rendered[] = $payload;
            }
        }

        $themeTokensCss = $settingsOverride !== null
            ? $renderer->renderThemeTokensCss($tenant, $pageId, $settingsOverride)
            : null;

        return $this->effectsBuilder->build($rendered, $themeTokensCss);
    }

    public function state(
        TenantContext $tenant,
        PageRepository $pages,
        string $pageId,
    ): JsonResponse {
        return response()->json([
            'data' => $pages->getState($tenant, $pageId),
        ]);
    }

    public function applyOps(
        Request $request,
        TenantContext $tenant,
        PageRepository $pages,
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
        PageRepository $pages,
        string $pageId,
    ): JsonResponse {
        return response()->json($pages->publish($tenant, $pageId));
    }

    public function updateThemeSettings(
        Request $request,
        TenantContext $tenant,
        ThemeSettingsRepository $themeSettings,
    ): JsonResponse {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
        ]);

        return response()->json(
            $themeSettings->updateSettings($tenant, $validated['settings']),
        );
    }
}
