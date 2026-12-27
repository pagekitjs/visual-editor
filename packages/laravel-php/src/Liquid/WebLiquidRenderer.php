<?php

namespace PagekitStudio\Liquid;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Render\ResourceLimits;
use PagekitStudio\Assets\AssetCollector;
use PagekitStudio\Assets\AssetContributorRegistry;
use PagekitStudio\Assets\ScriptAsset;
use PagekitStudio\Assets\StyleAsset;
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\Renderer;
use PagekitStudio\Data\RenderedSection;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\RenderResult;
use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Liquid\Drops\BlockDrop;
use PagekitStudio\Liquid\Drops\ColorDrop;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\Liquid\Drops\MenuDrop;
use PagekitStudio\Liquid\Drops\SectionDrop;
use PagekitStudio\Liquid\Drops\ThemeDrop;
use PagekitStudio\Pages\PageSchema;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Themes\Compiler\CompiledTheme;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeStyles;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;
use PagekitStudio\Themes\TokenNamespace;
use RuntimeException;

class WebLiquidRenderer implements Renderer
{
    /**
     * Per-request memoized theme packages keyed by digest.
     *
     * @var array<string, ThemePackage>
     */
    private array $packageCache = [];

    private readonly ThemeStyles $themeStyles;

    public function __construct(
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeTokenResolver $tokenResolver,
        private readonly ThemeTokenCssGenerator $cssGenerator,
        private readonly ThemeLiquidEnvironmentFactory $liquidFactory,
        private readonly PlatformBlockRegistry $platformBlocks,
        private readonly RichTextSanitizer $richTextSanitizer,
        private readonly ThemeStorage $themeStorage,
        private readonly ?ThemeCompiler $themeCompiler = null,
        private readonly ?MenuResolver $menuResolver = null,
        private readonly DropRegistry $dropRegistry = new DropRegistry,
        private readonly DynamicSourceResolver $dynamicSources = new DynamicSourceResolver,
        private readonly AssetContributorRegistry $assetContributors = new AssetContributorRegistry,
        ?ThemeStyles $themeStyles = null,
    ) {
        $this->themeStyles = $themeStyles ?? new ThemeStyles($this->cssGenerator);
    }

    public function render(RenderRequest $request, ?ResourceLimits $resourceLimits = null): RenderResult
    {
        $package = $this->loadPackage($request);
        $env = $this->liquidFactory->make(
            themeFiles: $package->files,
            resourceLimits: $resourceLimits,
            extraAllowedClasses: $this->dropRegistry->allowedClasses(),
        );

        $settingsSchema = $request->themeSettingsSchema !== [] ? $request->themeSettingsSchema : $package->settingsSchema;
        $tokenNamespace = $package->tokens();
        $tokens = $this->tokenResolver->resolve(
            $settingsSchema,
            $request->settings,
            $tokenNamespace,
        );

        $sharedDrops = $this->buildSharedDrops($request, $tokens['values'], $settingsSchema, $tokenNamespace);
        $registers = $this->baseRegisters($request);
        $tokensCss = $this->themeStyles->compile(
            package: $package,
            settingsSchema: $settingsSchema,
            settingsOverrides: $request->settings,
            env: $env,
            sharedDrops: $sharedDrops,
            registers: $registers,
        );

        $collector = new AssetCollector;
        $this->collectThemeGlobalAssets($package, $request, $collector);

        $warnings = [];
        $renderedSections = [];

        $sectionsMap = is_array($request->page['sections'] ?? null) ? $request->page['sections'] : [];
        $order = is_array($request->page['order'] ?? null) ? $request->page['order'] : [];

        foreach ($order as $sectionId) {
            if (! is_string($sectionId) || ! isset($sectionsMap[$sectionId]) || ! is_array($sectionsMap[$sectionId])) {
                continue;
            }

            $sectionData = $sectionsMap[$sectionId];

            if (($sectionData['disabled'] ?? false) === true) {
                continue;
            }

            $rendered = $this->renderSingleSectionInternal(
                env: $env,
                package: $package,
                request: $request,
                sectionId: $sectionId,
                sectionData: $sectionData,
                sharedDrops: $sharedDrops,
                collector: $collector,
            );

            $renderedSections[$sectionId] = $rendered->html;
            array_push($warnings, ...$rendered->warnings);
        }

        // Pre-render all defined regions so their CSS/JS is collected before layout renders
        $renderedRegions = [];

        foreach ($this->collectAllRegions($package, $request) as $regionId => $regionData) {
            $regionHtmlParts = [];
            $regionSections = is_array($regionData['sections'] ?? null) ? $regionData['sections'] : [];
            $regionOrder = is_array($regionData['order'] ?? null)
                ? $regionData['order']
                : array_keys($regionSections);

            foreach ($regionOrder as $secId) {
                if (! is_string($secId) || ! isset($regionSections[$secId]) || ! is_array($regionSections[$secId])) {
                    continue;
                }

                $secData = $regionSections[$secId];

                if (($secData['disabled'] ?? false) === true) {
                    continue;
                }

                $rendered = $this->renderSingleSectionInternal(
                    env: $env,
                    package: $package,
                    request: $request,
                    sectionId: $secId,
                    sectionData: $secData,
                    sharedDrops: $sharedDrops,
                    collector: $collector,
                );

                $regionHtmlParts[] = $rendered->html;
                $renderedSections[$secId] = $rendered->html;
                array_push($warnings, ...$rendered->warnings);
            }

            $regionHtml = implode("\n", $regionHtmlParts);
            $renderedRegions[$regionId] = $request->mode === RenderMode::Editor
                ? "<!--BEGIN region: {$regionId}-->\n{$regionHtml}\n<!--END region: {$regionId}-->"
                : $regionHtml;
        }

        // Collect host / plugin contributed assets
        $collector->addAssets($this->assetContributors->collectFor($request));

        $layoutName = is_string($request->page['layout'] ?? null) ? $request->page['layout'] : 'page';
        $layoutFile = "{$layoutName}.liquid";
        $layoutTemplate = $package->layouts[$layoutFile] ?? $package->layouts['page.liquid'] ?? '{% content_for_sections %}';

        $tokensStyleId = (string) $this->configValue('pagekit-studio.theme_tokens_style_id', 'studio-theme-tokens');
        $contentForHeader = $collector->renderHeader(
            cspNonce: $request->cspNonce,
            tokensCss: $tokensCss,
            tokensStyleId: $tokensStyleId,
        );
        $contentForFooter = $collector->renderFooter($request->cspNonce);

        $layoutContext = $env->newRenderContext(
            staticData: array_merge($sharedDrops, [
                'content_for_header' => $contentForHeader,
                'content_for_footer' => $contentForFooter,
                'csp_nonce' => $request->cspNonce ?? '',
            ]),
        );

        foreach ($registers as $regKey => $regVal) {
            $layoutContext->setRegister($regKey, $regVal);
        }

        $layoutContext->setRegister('content_for_header', $contentForHeader);
        $layoutContext->setRegister('content_for_footer', $contentForFooter);

        $renderedSectionsHtml = implode("\n", array_intersect_key($renderedSections, array_flip($order)));

        if ($request->mode === RenderMode::Editor) {
            $renderedSectionsHtml = "<!--BEGIN region: main-->\n{$renderedSectionsHtml}\n<!--END region: main-->";
        }

        $layoutContext->setRegister('rendered_sections_html', $renderedSectionsHtml);
        $layoutContext->setRegister('render_region', function (string $regionId) use ($renderedRegions, $request): string {
            if (array_key_exists($regionId, $renderedRegions)) {
                return $renderedRegions[$regionId];
            }

            return $request->mode === RenderMode::Editor
                ? "<!--BEGIN region: {$regionId}-->\n<!--END region: {$regionId}-->"
                : '';
        });

        $html = $env->parseString($layoutTemplate)->render($layoutContext);

        $defaultTitle = (string) ($this->configValue('pagekit-studio.default_title') ?? $this->configValue('app.name', 'Site'));
        $title = is_string($request->context['title'] ?? null) && $request->context['title'] !== ''
            ? $request->context['title']
            : $defaultTitle;

        return new RenderResult(
            html: $html,
            head: [
                'title' => $title,
                'meta' => [],
                'preload' => [],
            ],
            warnings: $warnings,
            sections: $renderedSections,
        );
    }

    /**
     * Compile the canonical theme token stylesheet via `ThemeStyles` — the exact same
     * compiler used by `content_for_header` during full-page rendering.
     */
    public function compileThemeStyles(RenderRequest $request, ?ResourceLimits $resourceLimits = null): string
    {
        $package = $this->loadPackage($request);
        $schema = $request->themeSettingsSchema !== [] ? $request->themeSettingsSchema : $package->settingsSchema;
        $tokenNamespace = $package->tokens();
        $env = $this->liquidFactory->make(
            themeFiles: $package->files,
            resourceLimits: $resourceLimits,
            extraAllowedClasses: $this->dropRegistry->allowedClasses(),
        );
        $tokens = $this->tokenResolver->resolve($schema, $request->settings, $tokenNamespace);
        $sharedDrops = $this->buildSharedDrops($request, $tokens['values'], $schema, $tokenNamespace);

        return $this->themeStyles->compile(
            package: $package,
            settingsSchema: $schema,
            settingsOverrides: $request->settings,
            env: $env,
            sharedDrops: $sharedDrops,
            registers: $this->baseRegisters($request),
        );
    }

    public function renderSection(RenderRequest $request, string $sectionId, ?ResourceLimits $resourceLimits = null): RenderedSection
    {
        $package = $this->loadPackage($request);
        $sectionsMap = is_array($request->page['sections'] ?? null) ? $request->page['sections'] : [];
        $sectionData = null;

        if (isset($sectionsMap[$sectionId]) && is_array($sectionsMap[$sectionId])) {
            $sectionData = $sectionsMap[$sectionId];
        } else {
            foreach ($this->collectAllRegions($package, $request) as $regionData) {
                if (is_array($regionData['sections'][$sectionId] ?? null)) {
                    $sectionData = $regionData['sections'][$sectionId];
                    break;
                }
            }
        }

        if ($sectionData === null) {
            throw new RuntimeException("Section '{$sectionId}' not found in page or regions.");
        }

        $env = $this->liquidFactory->make(
            themeFiles: $package->files,
            resourceLimits: $resourceLimits,
            extraAllowedClasses: $this->dropRegistry->allowedClasses(),
        );
        $settingsSchema = $request->themeSettingsSchema !== [] ? $request->themeSettingsSchema : $package->settingsSchema;
        $tokenNamespace = $package->tokens();
        $tokens = $this->tokenResolver->resolve(
            $settingsSchema,
            $request->settings,
            $tokenNamespace,
        );

        return $this->renderSingleSectionInternal(
            env: $env,
            package: $package,
            request: $request,
            sectionId: $sectionId,
            sectionData: $sectionData,
            sharedDrops: $this->buildSharedDrops($request, $tokens['values'], $settingsSchema, $tokenNamespace),
            collector: new AssetCollector,
        );
    }

    /**
     * Collect all theme-defined and tenant-overridden regions for this render request.
     *
     * Resolution precedence per region ID:
     * 1. Explicit `$request->regions[$id]`
     * 2. Persisted `$request->settings['regions'][$id]`
     * 3. Theme default `regions/{$id}.json` (`$package->regions[$id]`)
     *
     * @return array<string, array<string, mixed>>
     */
    private function collectAllRegions(ThemePackage $package, RenderRequest $request): array
    {
        $regions = $package->regions;

        if (is_array($request->settings['regions'] ?? null)) {
            foreach ($request->settings['regions'] as $regionId => $regionData) {
                if (is_string($regionId) && is_array($regionData)) {
                    $regions[$regionId] = $regionData;
                }
            }
        }

        foreach ($request->regions as $regionId => $regionData) {
            if (is_string($regionId) && is_array($regionData)) {
                $regions[$regionId] = $regionData;
            }
        }

        return $regions;
    }

    /**
     * @param  array<string, mixed>  $sectionData
     * @param  array<string, mixed>  $sharedDrops
     */
    private function renderSingleSectionInternal(
        Environment $env,
        ThemePackage $package,
        RenderRequest $request,
        string $sectionId,
        array $sectionData,
        array $sharedDrops,
        ?AssetCollector $collector = null,
    ): RenderedSection {
        $sectionCollector = new AssetCollector;
        $type = is_string($sectionData['type'] ?? null) ? $sectionData['type'] : '';
        $sectionPackage = $package->sections[$type] ?? null;
        $warnings = [];

        if ($sectionPackage === null || ! is_string($sectionPackage['web'] ?? null)) {
            return new RenderedSection(
                sectionId: $sectionId,
                type: $type,
                html: '',
                css: '',
                warnings: ["Section type '{$type}' has no web.liquid template in theme."],
            );
        }

        $rawSettings = is_array($sectionData['settings'] ?? null) ? $sectionData['settings'] : [];
        $compiled = $this->compilePackage($package);
        $schema = is_array($compiled?->sections[$type]['schema'] ?? null)
            ? $compiled->sections[$type]['schema']
            : (is_array($sectionPackage['schema'] ?? null) ? $sectionPackage['schema'] : []);
        $requestPath = is_string($request->context['request_path'] ?? null) ? $request->context['request_path'] : '/';
        $tokenNamespace = $package->tokens();
        $rawPalette = ($sharedDrops['theme'] ?? null) instanceof ThemeDrop
            ? $sharedDrops['theme']->rawPalette()
            : [];

        $resolvedSettings = $this->dynamicSources->resolveSettings($rawSettings, $sharedDrops);
        $sanitizedSettings = $this->hydrateSettingsDrops(
            $this->sanitizeSectionSettings($resolvedSettings, $schema),
            is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
            $rawPalette,
            $requestPath,
            $tokenNamespace,
        );

        $sectionProvides = is_array($schema['provides'] ?? null) ? $schema['provides'] : [];
        $childScope = array_merge(
            $sharedDrops,
            $this->dynamicSources->resolveProvides($sectionProvides, $sanitizedSettings, $sharedDrops),
        );

        $blockDrops = $this->buildBlockDropsRecursive(
            containerData: $sectionData,
            sectionId: $sectionId,
            sectionSchema: $schema,
            compiled: $compiled,
            package: $package,
            request: $request,
            scope: $childScope,
            rawPalette: $rawPalette,
            requestPath: $requestPath,
            depth: 1,
        );

        $sectionEditorAttrs = $request->mode === RenderMode::Editor
            ? sprintf(
                'data-block="%s" data-block-type="section:%s" data-section-id="%s" data-section-type="%s"',
                e($sectionId),
                e($type),
                e($sectionId),
                e($type),
            )
            : '';

        $sectionDrop = new SectionDrop(
            id: $sectionId,
            type: $type,
            settings: $sanitizedSettings,
            blocks: $blockDrops,
            disabled: false,
            editor_attributes: $sectionEditorAttrs,
        );

        $renderBlockFn = null;
        $renderStaticBlockFn = null;

        $renderBlockFn = function (BlockDrop $block, SectionDrop $section, ?array $extraScope = null) use (
            $env,
            $package,
            $compiled,
            $sharedDrops,
            $request,
            $sectionCollector,
            $collector,
            &$renderBlockFn,
            &$renderStaticBlockFn,
        ): string {
            $blockTemplatePath = "blocks/{$block->type}/web.liquid";
            $blockTemplate = $package->files[$blockTemplatePath] ?? null;

            if (! is_string($blockTemplate)) {
                return '';
            }

            // Collect block-level style.css / script.js and schema assets ONLY when rendered (P6)
            $this->collectBlockAssets($block->type, $package, $compiled, $request, $sectionCollector, $collector);

            $blockContext = $env->newRenderContext(
                staticData: array_merge($sharedDrops, $extraScope ?? [], [
                    'section' => $section,
                    'block' => $block,
                ]),
            );
            foreach ($this->baseRegisters($request) as $regKey => $regVal) {
                $blockContext->setRegister($regKey, $regVal);
            }
            $blockContext->setRegister('render_block', $renderBlockFn);
            $blockContext->setRegister('render_static_block', $renderStaticBlockFn);

            return $env->parseString($blockTemplate)->render($blockContext);
        };

        $renderStaticBlockFn = function (
            string $blockType,
            string $blockId,
            array $extraContext,
            RenderContext $callerContext,
        ) use (
            $sectionId,
            $sectionData,
            $schema,
            $compiled,
            $package,
            $request,
            $childScope,
            $rawPalette,
            $requestPath,
            $tokenNamespace,
            $sectionDrop,
            &$renderBlockFn,
        ): string {
            $activeBlock = $callerContext->get('block');
            $existingDrop = null;

            $searchList = $activeBlock instanceof BlockDrop ? $activeBlock->blocks : $sectionDrop->blocks;

            foreach ($searchList as $candidate) {
                if ($candidate instanceof BlockDrop && $candidate->id === $blockId) {
                    $existingDrop = $candidate;
                    break;
                }
            }

            if ($existingDrop !== null && $existingDrop->disabled) {
                return '';
            }

            $staticScope = array_merge($childScope, $extraContext);

            if ($existingDrop === null) {
                $persisted = is_array($sectionData['blocks'][$blockId] ?? null) ? $sectionData['blocks'][$blockId] : [];
                $rawBlockSettings = is_array($persisted['settings'] ?? null)
                    ? $persisted['settings']
                    : $this->extractDefaultBlockSettings($blockType, $compiled, $package);

                $resolvedBlockSettings = $this->dynamicSources->resolveSettings($rawBlockSettings, $staticScope);
                $sanitizedBlockSettings = $this->sanitizeBlockSettings($resolvedBlockSettings, $schema, $blockType, $compiled);
                $hydratedBlockSettings = $this->hydrateBlockSettingsDrops($sanitizedBlockSettings, $schema, $blockType, $package, $rawPalette, $requestPath, $tokenNamespace);

                $isUuid = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $blockId) === 1;
                $dataBlockAttr = $isUuid ? $blockId : "{$sectionId}.{$blockId}";
                $editorAttrs = $request->mode === RenderMode::Editor
                    ? sprintf(
                        'data-block="%s" data-block-id="%s" data-block-type="%s" data-block-static="true"',
                        e($dataBlockAttr),
                        e($blockId),
                        e($blockType),
                    )
                    : '';

                $existingDrop = new BlockDrop(
                    id: $blockId,
                    type: $blockType,
                    settings: $hydratedBlockSettings,
                    disabled: false,
                    editor_attributes: $editorAttrs,
                    blocks: [],
                    static: true,
                );
            }

            return $renderBlockFn($existingDrop, $sectionDrop, $extraContext);
        };

        $context = $env->newRenderContext(
            staticData: array_merge($sharedDrops, [
                'section' => $sectionDrop,
            ]),
        );
        foreach ($this->baseRegisters($request) as $regKey => $regVal) {
            $context->setRegister($regKey, $regVal);
        }
        $context->setRegister('render_platform_block', function (string $blockType, RenderContext $ctx) use ($sanitizedSettings, $request): string {
            return $this->platformBlocks->render($blockType, $sanitizedSettings, $request->context, $request->mode);
        });
        $context->setRegister('render_block', $renderBlockFn);
        $context->setRegister('render_static_block', $renderStaticBlockFn);

        // Collect section-level style.css / script.js and schema assets ONLY when rendered (P6)
        $this->collectSectionAssets($type, $sectionPackage, $schema, $package, $request, $sectionCollector, $collector);

        $html = $env->parseString($sectionPackage['web'])->render($context);
        $stylesMap = $sectionCollector->toComponentStyleMap();
        $scriptsList = $sectionCollector->toComponentScripts();
        $css = is_string($sectionPackage['style'] ?? null) ? $sectionPackage['style'] : '';

        return new RenderedSection(
            sectionId: $sectionId,
            type: $type,
            html: $html,
            css: $css,
            warnings: $warnings,
            styles: $stylesMap,
            scripts: $scriptsList,
        );
    }

    /**
     * Recursively hydrate `BlockDrop[]` up to `PageSchema::MAX_BLOCK_DEPTH`.
     *
     * @param  array<string, mixed>  $containerData
     * @param  array<string, mixed>  $sectionSchema
     * @param  array<string, mixed>  $scope
     * @param  array<string, string>  $rawPalette
     * @return array<int, BlockDrop>
     */
    private function buildBlockDropsRecursive(
        array $containerData,
        string $sectionId,
        array $sectionSchema,
        ?CompiledTheme $compiled,
        ThemePackage $package,
        RenderRequest $request,
        array $scope,
        array $rawPalette,
        string $requestPath,
        int $depth,
    ): array {
        if ($depth > PageSchema::MAX_BLOCK_DEPTH) {
            return [];
        }

        $blocksMap = is_array($containerData['blocks'] ?? null) ? $containerData['blocks'] : [];
        $blockOrder = is_array($containerData['block_order'] ?? null) ? $containerData['block_order'] : [];
        $drops = [];

        foreach ($blockOrder as $blockId) {
            if (! is_string($blockId) || ! isset($blocksMap[$blockId]) || ! is_array($blocksMap[$blockId])) {
                continue;
            }

            $blockData = $blocksMap[$blockId];
            $isDisabled = ($blockData['disabled'] ?? false) === true;
            $isStatic = ($blockData['static'] ?? false) === true;

            if ($isDisabled && ! $isStatic) {
                continue;
            }

            $childBlockType = is_string($blockData['type'] ?? null) ? $blockData['type'] : '';
            $rawBlockSettings = is_array($blockData['settings'] ?? null) ? $blockData['settings'] : [];
            $resolvedBlockSettings = $this->dynamicSources->resolveSettings($rawBlockSettings, $scope);
            $sanitizedBlockSettings = $this->sanitizeBlockSettings($resolvedBlockSettings, $sectionSchema, $childBlockType, $compiled);
            $hydratedBlockSettings = $this->hydrateBlockSettingsDrops($sanitizedBlockSettings, $sectionSchema, $childBlockType, $package, $rawPalette, $requestPath, $package->tokens());

            $blockSchema = $compiled?->blocks[$childBlockType]['schema'] ?? [];
            $blockProvides = is_array($blockSchema['provides'] ?? null) ? $blockSchema['provides'] : [];
            $childScope = array_merge(
                $scope,
                $this->dynamicSources->resolveProvides($blockProvides, $hydratedBlockSettings, $scope),
            );

            $nestedDrops = $this->buildBlockDropsRecursive(
                containerData: $blockData,
                sectionId: $sectionId,
                sectionSchema: $sectionSchema,
                compiled: $compiled,
                package: $package,
                request: $request,
                scope: $childScope,
                rawPalette: $rawPalette,
                requestPath: $requestPath,
                depth: $depth + 1,
            );

            $isUuidBlockId = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $blockId) === 1;
            $dataBlockAttr = $isUuidBlockId ? $blockId : "{$sectionId}.{$blockId}";
            $staticAttr = $isStatic ? ' data-block-static="true"' : '';
            $blockEditorAttrs = $request->mode === RenderMode::Editor
                ? sprintf(
                    'data-block="%s" data-block-id="%s" data-block-type="%s"%s',
                    e($dataBlockAttr),
                    e($blockId),
                    e($childBlockType),
                    $staticAttr,
                )
                : '';

            $drops[] = new BlockDrop(
                id: $blockId,
                type: $childBlockType,
                settings: $hydratedBlockSettings,
                disabled: $isDisabled,
                editor_attributes: $blockEditorAttrs,
                blocks: $nestedDrops,
                static: $isStatic,
            );
        }

        return $drops;
    }

    /**
     * Extract default settings from a shared block schema for unpersisted static blocks.
     *
     * @return array<string, mixed>
     */
    private function extractDefaultBlockSettings(string $blockType, ?CompiledTheme $compiled, ThemePackage $package): array
    {
        $defs = [];

        if (is_array($compiled?->blocks[$blockType]['schema']['settings'] ?? null)) {
            $defs = $compiled->blocks[$blockType]['schema']['settings'];
        } else {
            $path = "blocks/{$blockType}/schema.json";

            if (isset($package->files[$path])) {
                $decoded = json_decode($package->files[$path], true);

                if (is_array($decoded['settings'] ?? null)) {
                    $defs = $decoded['settings'];
                }
            }
        }

        $defaults = [];

        foreach ($defs as $def) {
            if (is_array($def) && is_string($def['id'] ?? null) && array_key_exists('default', $def)) {
                $defaults[$def['id']] = $def['default'];
            }
        }

        return $defaults;
    }

    /**
     * Build shared Liquid drops for the render request: host-registered drops
     * from `DropRegistry` merged with the core `theme` drop (core always wins).
     *
     * @param  array<string, mixed>  $resolvedTokens
     * @param  array<string, mixed>  $settingsSchema
     * @return array<string, mixed>
     */
    private function buildSharedDrops(
        RenderRequest $request,
        array $resolvedTokens,
        array $settingsSchema = [],
        ?TokenNamespace $tokens = null,
    ): array {
        return array_merge(
            $this->dropRegistry->resolveForRequest($request),
            [
                'theme' => new ThemeDrop(
                    id: $request->themeId,
                    version: $request->themeVersion,
                    digest: $request->themeDigest,
                    settings: $resolvedTokens,
                    settingsSchema: $settingsSchema,
                    tokens: $tokens,
                ),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function sanitizeSectionSettings(array $settings, array $schema): array
    {
        $defs = is_array($schema['settings'] ?? null) ? $schema['settings'] : [];

        return $this->applySettingSanitization($settings, $defs);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function sanitizeBlockSettings(array $settings, array $schema, string $blockType, ?CompiledTheme $compiled = null): array
    {
        if (is_array($compiled?->blocks[$blockType]['schema']['settings'] ?? null)) {
            return $this->applySettingSanitization($settings, $compiled->blocks[$blockType]['schema']['settings']);
        }

        $blocks = is_array($schema['blocks'] ?? null) ? $schema['blocks'] : [];

        foreach ($blocks as $blockDef) {
            if (is_array($blockDef) && ($blockDef['type'] ?? null) === $blockType) {
                $defs = is_array($blockDef['settings'] ?? null) ? $blockDef['settings'] : [];

                return $this->applySettingSanitization($settings, $defs);
            }
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $defs
     * @return array<string, mixed>
     */
    private function applySettingSanitization(array $settings, array $defs): array
    {
        $typesById = [];

        foreach ($defs as $def) {
            if (is_string($def['id'] ?? null) && is_string($def['type'] ?? null)) {
                $typesById[$def['id']] = $def['type'];
            }
        }

        foreach ($settings as $key => $value) {
            if (is_string($value) && in_array($typesById[$key] ?? null, ['richtext', 'inline_richtext'], true)) {
                $settings[$key] = $this->richTextSanitizer->sanitize($value);
            }
        }

        return $settings;
    }

    /**
     * Hydrate `palette_color` into `ColorDrop` and `link_list` handles into `MenuDrop`.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $defs
     * @param  array<string, string>  $palette
     * @return array<string, mixed>
     */
    private function hydrateSettingsDrops(
        array $settings,
        array $defs,
        array $palette,
        string $requestPath,
        ?TokenNamespace $tokens = null,
    ): array {
        $typesById = [];

        foreach ($defs as $def) {
            if (is_string($def['id'] ?? null) && is_string($def['type'] ?? null)) {
                $typesById[$def['id']] = $def['type'];
            }
        }

        $menuHandles = [];

        foreach ($settings as $key => $value) {
            if (($typesById[$key] ?? null) === 'link_list' && is_string($value) && $value !== '') {
                $menuHandles[] = $value;
            }
        }

        $resolvedMenus = ($menuHandles !== [] && $this->menuResolver !== null)
            ? $this->menuResolver->resolve($menuHandles, $requestPath)
            : [];

        foreach ($settings as $key => $value) {
            $type = $typesById[$key] ?? null;

            if ($type === 'palette_color' && $value !== null && $value !== '') {
                $drop = ColorDrop::fromValue($value, $palette, $tokens);
                if ($drop !== null) {
                    $settings[$key] = $drop;
                }
            } elseif ($type === 'link_list' && is_string($value)) {
                $settings[$key] = $resolvedMenus[$value] ?? MenuDrop::empty($value);
            }
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $sectionSchema
     * @param  array<string, string>  $palette
     * @return array<string, mixed>
     */
    private function hydrateBlockSettingsDrops(
        array $settings,
        array $sectionSchema,
        string $blockType,
        ThemePackage $package,
        array $palette,
        string $requestPath,
        ?TokenNamespace $tokens = null,
    ): array {
        $defs = [];
        $sharedSchemaPath = "blocks/{$blockType}/schema.json";

        if (isset($package->files[$sharedSchemaPath])) {
            $decoded = json_decode($package->files[$sharedSchemaPath], true);
            if (is_array($decoded['settings'] ?? null)) {
                $defs = $decoded['settings'];
            }
        }

        if ($defs === [] && is_array($sectionSchema['blocks'] ?? null)) {
            foreach ($sectionSchema['blocks'] as $blockDef) {
                if (is_array($blockDef) && ($blockDef['type'] ?? null) === $blockType && is_array($blockDef['settings'] ?? null)) {
                    $defs = $blockDef['settings'];
                    break;
                }
            }
        }

        return $this->hydrateSettingsDrops($settings, $defs, $palette, $requestPath, $tokens);
    }

    private function compilePackage(ThemePackage $package): ?CompiledTheme
    {
        if ($this->themeCompiler === null) {
            return null;
        }

        try {
            return $this->themeCompiler->compile($package);
        } catch (\Throwable) {
            return null;
        }
    }

    private function loadPackage(RenderRequest $request): ThemePackage
    {
        if (isset($this->packageCache[$request->themeDigest])) {
            return $this->packageCache[$request->themeDigest];
        }

        return $this->packageCache[$request->themeDigest] = $this->packageLoader->loadFromLocator(
            $request->themeFilesPath,
            $this->themeStorage,
        );
    }

    private function configValue(string $key, mixed $default = null): mixed
    {
        if (function_exists('app') && app()->bound('config')) {
            return config($key, $default);
        }

        return $default;
    }

    /**
     * @return array<string, mixed>
     */
    private function baseRegisters(RenderRequest $request): array
    {
        return [
            'theme_id' => $request->themeId,
            'theme_digest' => $request->themeDigest,
            'font_catalogue' => (array) $this->configValue('pagekit-studio.fonts', []),
        ];
    }

    private function collectThemeGlobalAssets(ThemePackage $package, RenderRequest $request, AssetCollector $collector): void
    {
        $manifest = $package->themeManifest();

        foreach ($manifest->assetStyles as $entry) {
            $delivery = $entry['delivery'] ?? $manifest->assetDelivery;
            $style = $this->resolveDeclaredStyleAsset(
                id: 'theme:style:'.$entry['src'],
                src: $entry['src'],
                delivery: $delivery,
                media: $entry['media'] ?? null,
                priority: AssetCollector::PRIORITY_GLOBAL,
                package: $package,
                request: $request,
            );

            if ($style !== null) {
                $collector->addStyle($style);
            }
        }

        foreach ($manifest->assetScripts as $entry) {
            $delivery = $entry['delivery'] ?? $manifest->assetDelivery;
            $script = $this->resolveDeclaredScriptAsset(
                id: 'theme:script:'.$entry['src'],
                src: $entry['src'],
                delivery: $delivery,
                defer: $entry['defer'] ?? true,
                async: $entry['async'] ?? false,
                module: $entry['module'] ?? false,
                priority: AssetCollector::PRIORITY_GLOBAL,
                package: $package,
                request: $request,
            );

            if ($script !== null) {
                $collector->addScript($script);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $sectionPackage
     * @param  array<string, mixed>  $schema
     */
    private function collectSectionAssets(
        string $sectionType,
        array $sectionPackage,
        array $schema,
        ThemePackage $package,
        RenderRequest $request,
        AssetCollector $sectionCollector,
        ?AssetCollector $pageCollector,
    ): void {
        $style = is_string($sectionPackage['style'] ?? null) ? trim($sectionPackage['style']) : '';

        if ($style !== '') {
            $asset = StyleAsset::inline("section:{$sectionType}", $style, priority: AssetCollector::PRIORITY_COMPONENT);
            $sectionCollector->addStyle($asset);
            $pageCollector?->addStyle($asset);
        }

        $script = is_string($sectionPackage['script'] ?? null) ? trim($sectionPackage['script']) : '';

        if ($script !== '') {
            $asset = ScriptAsset::inline("section:{$sectionType}", $script, priority: AssetCollector::PRIORITY_COMPONENT);
            $sectionCollector->addScript($asset);
            $pageCollector?->addScript($asset);
        }

        $this->collectSchemaDeclaredAssets("section:{$sectionType}", $schema, $package, $request, $sectionCollector, $pageCollector);
    }

    private function collectBlockAssets(
        string $blockType,
        ThemePackage $package,
        ?CompiledTheme $compiled,
        RenderRequest $request,
        AssetCollector $sectionCollector,
        ?AssetCollector $pageCollector,
    ): void {
        $blockCss = $compiled?->blocks[$blockType]['style'] ?? $package->files["blocks/{$blockType}/style.css"] ?? null;

        if (is_string($blockCss) && trim($blockCss) !== '') {
            $asset = StyleAsset::inline("block:{$blockType}", trim($blockCss), priority: AssetCollector::PRIORITY_COMPONENT);
            $sectionCollector->addStyle($asset);
            $pageCollector?->addStyle($asset);
        }

        $blockJs = $compiled?->blocks[$blockType]['script'] ?? $package->files["blocks/{$blockType}/script.js"] ?? null;

        if (is_string($blockJs) && trim($blockJs) !== '') {
            $asset = ScriptAsset::inline("block:{$blockType}", trim($blockJs), priority: AssetCollector::PRIORITY_COMPONENT);
            $sectionCollector->addScript($asset);
            $pageCollector?->addScript($asset);
        }

        $blockSchema = is_array($compiled?->blocks[$blockType]['schema'] ?? null)
            ? $compiled->blocks[$blockType]['schema']
            : [];
        $this->collectSchemaDeclaredAssets("block:{$blockType}", $blockSchema, $package, $request, $sectionCollector, $pageCollector);
    }

    /**
     * Collect optional `assets: { styles: [...], scripts: [...] }` declared in a section or block `schema.json`.
     *
     * @param  array<string, mixed>  $schema
     */
    private function collectSchemaDeclaredAssets(
        string $ownerPrefix,
        array $schema,
        ThemePackage $package,
        RenderRequest $request,
        AssetCollector $sectionCollector,
        ?AssetCollector $pageCollector,
    ): void {
        $assets = is_array($schema['assets'] ?? null) ? $schema['assets'] : null;

        if ($assets === null) {
            return;
        }

        $defaultDelivery = $package->themeManifest()->assetDelivery;

        if (is_array($assets['styles'] ?? null)) {
            foreach ($assets['styles'] as $entry) {
                $src = is_string($entry) ? $entry : (is_array($entry) && is_string($entry['src'] ?? null) ? $entry['src'] : '');

                if (trim($src) === '') {
                    continue;
                }

                $delivery = is_array($entry) && (($entry['delivery'] ?? null) === 'inline' || ($entry['delivery'] ?? null) === 'link')
                    ? $entry['delivery']
                    : $defaultDelivery;
                $media = is_array($entry) && is_string($entry['media'] ?? null) ? $entry['media'] : null;

                $asset = $this->resolveDeclaredStyleAsset(
                    id: "{$ownerPrefix}:style:{$src}",
                    src: $src,
                    delivery: $delivery,
                    media: $media,
                    priority: AssetCollector::PRIORITY_COMPONENT,
                    package: $package,
                    request: $request,
                );

                if ($asset !== null) {
                    $sectionCollector->addStyle($asset);
                    $pageCollector?->addStyle($asset);
                }
            }
        }

        if (is_array($assets['scripts'] ?? null)) {
            foreach ($assets['scripts'] as $entry) {
                $src = is_string($entry) ? $entry : (is_array($entry) && is_string($entry['src'] ?? null) ? $entry['src'] : '');

                if (trim($src) === '') {
                    continue;
                }

                $delivery = is_array($entry) && (($entry['delivery'] ?? null) === 'inline' || ($entry['delivery'] ?? null) === 'link')
                    ? $entry['delivery']
                    : $defaultDelivery;

                $asset = $this->resolveDeclaredScriptAsset(
                    id: "{$ownerPrefix}:script:{$src}",
                    src: $src,
                    delivery: $delivery,
                    defer: is_array($entry) && is_bool($entry['defer'] ?? null) ? $entry['defer'] : true,
                    async: is_array($entry) && is_bool($entry['async'] ?? null) ? $entry['async'] : false,
                    module: is_array($entry) && is_bool($entry['module'] ?? null) ? $entry['module'] : false,
                    priority: AssetCollector::PRIORITY_COMPONENT,
                    package: $package,
                    request: $request,
                );

                if ($asset !== null) {
                    $sectionCollector->addScript($asset);
                    $pageCollector?->addScript($asset);
                }
            }
        }
    }

    /**
     * @param  'link'|'inline'  $delivery
     */
    private function resolveDeclaredStyleAsset(
        string $id,
        string $src,
        string $delivery,
        ?string $media,
        int $priority,
        ThemePackage $package,
        RenderRequest $request,
    ): ?StyleAsset {
        $normalized = ltrim(str_replace('\\', '/', trim($src)), '/');

        if ($normalized === '') {
            return null;
        }

        if ($delivery === 'inline') {
            $fileContents = $package->files[$normalized] ?? $package->files["assets/{$normalized}"] ?? null;

            return is_string($fileContents) && trim($fileContents) !== ''
                ? StyleAsset::inline($id, $fileContents, $media, $priority)
                : null;
        }

        return StyleAsset::link($id, $this->buildThemeAssetUrl($normalized, $request), $media, $priority);
    }

    /**
     * @param  'link'|'inline'  $delivery
     */
    private function resolveDeclaredScriptAsset(
        string $id,
        string $src,
        string $delivery,
        bool $defer,
        bool $async,
        bool $module,
        int $priority,
        ThemePackage $package,
        RenderRequest $request,
    ): ?ScriptAsset {
        $normalized = ltrim(str_replace('\\', '/', trim($src)), '/');

        if ($normalized === '') {
            return null;
        }

        if ($delivery === 'inline') {
            $fileContents = $package->files[$normalized] ?? $package->files["assets/{$normalized}"] ?? null;

            return is_string($fileContents) && trim($fileContents) !== ''
                ? ScriptAsset::inline($id, $fileContents, $module, $priority)
                : null;
        }

        return ScriptAsset::link($id, $this->buildThemeAssetUrl($normalized, $request), $defer, $async, $module, $priority);
    }

    private function buildThemeAssetUrl(string $path, RenderRequest $request): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        $relative = str_starts_with($path, 'assets/') ? substr($path, strlen('assets/')) : $path;
        $safeTheme = preg_replace('/[^a-zA-Z0-9_-]/', '', $request->themeId) ?: 'default';
        $safeDigest = preg_replace('/[^a-zA-Z0-9_-]/', '', str_replace('sha256:', '', $request->themeDigest)) ?: 'default';

        return "/_theme/{$safeTheme}/{$safeDigest}/assets/{$relative}";
    }
}
