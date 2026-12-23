<?php

namespace PagekitStudio\Laravel\Liquid;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Render\ResourceLimits;
use RuntimeException;
use PagekitStudio\Laravel\Contracts\MenuResolver;
use PagekitStudio\Laravel\Contracts\Renderer;
use PagekitStudio\Laravel\Data\RenderedSection;
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Data\RenderResult;
use PagekitStudio\Laravel\Data\ThemePackage;
use PagekitStudio\Laravel\Documents\RichTextSanitizer;
use PagekitStudio\Laravel\Enums\RenderMode;
use PagekitStudio\Laravel\Liquid\Drops\BlockDrop;
use PagekitStudio\Laravel\Liquid\Drops\ColorDrop;
use PagekitStudio\Laravel\Liquid\Drops\DocumentDrop;
use PagekitStudio\Laravel\Liquid\Drops\MemberDrop;
use PagekitStudio\Laravel\Liquid\Drops\MenuDrop;
use PagekitStudio\Laravel\Liquid\Drops\ProductDrop;
use PagekitStudio\Laravel\Liquid\Drops\SectionDrop;
use PagekitStudio\Laravel\Liquid\Drops\ThemeDrop;
use PagekitStudio\Laravel\Liquid\Drops\WorkspaceDrop;
use PagekitStudio\Laravel\Storage\Contracts\ThemeStorage;
use PagekitStudio\Laravel\Themes\Compiler\CompiledTheme;
use PagekitStudio\Laravel\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Laravel\Themes\ThemePackageLoader;
use PagekitStudio\Laravel\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Laravel\Themes\ThemeTokenResolver;

class WebLiquidRenderer implements Renderer
{
    /**
     * Per-request memoized theme packages keyed by digest.
     *
     * @var array<string, ThemePackage>
     */
    private array $packageCache = [];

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
    ) {}

    public function render(RenderRequest $request, ?ResourceLimits $resourceLimits = null): RenderResult
    {
        $package = $this->loadPackage($request);
        $env = $this->liquidFactory->make($package->files, $resourceLimits);

        $tokens = $this->tokenResolver->resolve($request->themeSettingsSchema !== [] ? $request->themeSettingsSchema : $package->settingsSchema, $request->settings);
        $tokensCss = $this->cssGenerator->generateRootCss(
            $request->themeSettingsSchema !== [] ? $request->themeSettingsSchema : $package->settingsSchema,
            $request->settings,
        );

        $sharedDrops = $this->buildSharedDrops($request, $tokens['values']);
        $warnings = [];
        $renderedSections = [];
        $sectionStyles = [];

        $sectionsMap = is_array($request->document['sections'] ?? null) ? $request->document['sections'] : [];
        $order = is_array($request->document['order'] ?? null) ? $request->document['order'] : [];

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
            );

            $renderedSections[$sectionId] = $rendered->html;

            if ($rendered->css !== '') {
                $sectionStyles[$rendered->type] = $rendered->css;
            }

            array_push($warnings, ...$rendered->warnings);
        }

        // Collect chrome section styles if header/footer exist
        foreach (['header', 'footer'] as $chromeType) {
            $chromeCss = $package->sections[$chromeType]['style'] ?? null;

            if (is_string($chromeCss) && $chromeCss !== '') {
                $sectionStyles[$chromeType] = $chromeCss;
            }
        }

        $layoutName = is_string($request->document['layout'] ?? null) ? $request->document['layout'] : 'page';
        $layoutFile = "{$layoutName}.liquid";
        $layoutTemplate = $package->layouts[$layoutFile] ?? $package->layouts['page.liquid'] ?? '{% content_for_sections %}';

        $nonceAttr = $request->cspNonce !== null ? ' nonce="'.e($request->cspNonce).'"' : '';
        $combinedStyles = trim($this->platformBaseCss()."\n".implode("\n", $sectionStyles));
        $themeStylesTag = $combinedStyles !== '' ? "<style{$nonceAttr}>\n{$combinedStyles}\n</style>" : '';

        $layoutContext = $env->newRenderContext(
            staticData: array_merge($sharedDrops, [
                'theme_tokens_css' => $tokensCss,
                'theme_styles' => $themeStylesTag,
                'csp_nonce' => $request->cspNonce ?? '',
            ]),
        );
        $layoutContext->setRegister('theme_digest', $request->themeDigest);
        $layoutContext->setRegister('font_catalogue', (array) config('pagekit-studio.fonts', []));

        $renderedSectionsHtml = implode("\n", $renderedSections);

        if ($request->mode === RenderMode::Editor) {
            $renderedSectionsHtml = "<!--BEGIN region: main-->\n{$renderedSectionsHtml}\n<!--END region: main-->";
        }

        $layoutContext->setRegister('rendered_sections_html', $renderedSectionsHtml);
        $layoutContext->setRegister('render_static_section', function (string $staticType) use ($env, $package, $request, $sharedDrops): string {
            $sectionData = $this->resolveChromeSectionData($staticType, $request);

            if (($sectionData['disabled'] ?? false) === true) {
                return $request->mode === RenderMode::Editor
                    ? "<!--BEGIN region: {$staticType}-->\n<!--END region: {$staticType}-->"
                    : '';
            }

            $rendered = $this->renderSingleSectionInternal(
                env: $env,
                package: $package,
                request: $request,
                sectionId: $staticType,
                sectionData: $sectionData,
                sharedDrops: $sharedDrops,
                isStaticChrome: false,
            );

            if ($request->mode === RenderMode::Editor) {
                return "<!--BEGIN region: {$staticType}-->\n{$rendered->html}\n<!--END region: {$staticType}-->";
            }

            return $rendered->html;
        });

        $html = $env->parseString($layoutTemplate)->render($layoutContext);

        $defaultTitle = (string) (config('pagekit-studio.default_title') ?? config('app.name', 'Site'));
        $title = is_string($request->context['title'] ?? null)
            ? $request->context['title']
            : (is_string($request->context['workspace']['name'] ?? null) ? $request->context['workspace']['name'] : $defaultTitle);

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

    public function renderSection(RenderRequest $request, string $sectionId, ?ResourceLimits $resourceLimits = null): RenderedSection
    {
        $sectionsMap = is_array($request->document['sections'] ?? null) ? $request->document['sections'] : [];

        if (isset($sectionsMap[$sectionId]) && is_array($sectionsMap[$sectionId])) {
            $sectionData = $sectionsMap[$sectionId];
        } elseif ($sectionId === 'header' || $sectionId === 'footer') {
            $sectionData = $this->resolveChromeSectionData($sectionId, $request);
        } else {
            throw new RuntimeException("Section '{$sectionId}' not found in document.");
        }

        $package = $this->loadPackage($request);
        $env = $this->liquidFactory->make($package->files, $resourceLimits);
        $tokens = $this->tokenResolver->resolve(
            $request->themeSettingsSchema !== [] ? $request->themeSettingsSchema : $package->settingsSchema,
            $request->settings,
        );

        return $this->renderSingleSectionInternal(
            env: $env,
            package: $package,
            request: $request,
            sectionId: $sectionId,
            sectionData: $sectionData,
            sharedDrops: $this->buildSharedDrops($request, $tokens['values']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveChromeSectionData(string $staticType, RenderRequest $request): array
    {
        $savedChrome = is_array($request->settings["{$staticType}_section"] ?? null)
            ? $request->settings["{$staticType}_section"]
            : [];
        $staticSettings = is_array($savedChrome['settings'] ?? null) ? $savedChrome['settings'] : [];

        $sectionData = [
            'type' => $staticType,
            'settings' => $staticSettings,
        ];

        if (is_bool($savedChrome['disabled'] ?? null)) {
            $sectionData['disabled'] = $savedChrome['disabled'];
        }

        if (is_array($savedChrome['blocks'] ?? null)) {
            $sectionData['blocks'] = $savedChrome['blocks'];
            $sectionData['block_order'] = is_array($savedChrome['block_order'] ?? null)
                ? array_values($savedChrome['block_order'])
                : array_keys($savedChrome['blocks']);
        }

        return $sectionData;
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
        bool $isStaticChrome = false,
    ): RenderedSection {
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
        $rawPalette = is_array($sharedDrops['theme']?->settings['color_palette'] ?? null)
            ? $sharedDrops['theme']->settings['color_palette']
            : (is_array($request->settings['color_palette'] ?? null) ? $request->settings['color_palette'] : []);
        $sanitizedSettings = $this->hydrateSettingsDrops(
            $this->sanitizeSectionSettings($rawSettings, $schema),
            is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
            $rawPalette,
            $requestPath,
        );

        $blockDrops = [];
        $blocksMap = is_array($sectionData['blocks'] ?? null) ? $sectionData['blocks'] : [];
        $blockOrder = is_array($sectionData['block_order'] ?? null) ? $sectionData['block_order'] : [];

        foreach ($blockOrder as $blockId) {
            if (! is_string($blockId) || ! isset($blocksMap[$blockId]) || ! is_array($blocksMap[$blockId])) {
                continue;
            }

            $blockData = $blocksMap[$blockId];

            if (($blockData['disabled'] ?? false) === true) {
                continue;
            }

            $blockSettings = is_array($blockData['settings'] ?? null) ? $blockData['settings'] : [];
            $childBlockType = is_string($blockData['type'] ?? null) ? $blockData['type'] : '';
            $blockSettings = $this->sanitizeBlockSettings($blockSettings, $schema, $childBlockType);
            $blockSettings = $this->hydrateBlockSettingsDrops($blockSettings, $schema, $childBlockType, $package, $rawPalette, $requestPath);

            $isUuidBlockId = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $blockId) === 1;
            $dataBlockAttr = $isUuidBlockId ? $blockId : "{$sectionId}.{$blockId}";
            $blockEditorAttrs = $request->mode === RenderMode::Editor
                ? sprintf(
                    'data-block="%s" data-block-id="%s" data-block-type="%s"',
                    e($dataBlockAttr),
                    e($blockId),
                    e($childBlockType),
                )
                : '';

            $blockDrops[] = new BlockDrop(
                id: $blockId,
                type: $childBlockType,
                settings: $blockSettings,
                disabled: false,
                editor_attributes: $blockEditorAttrs,
            );
        }

        $sectionEditorAttrs = (! $isStaticChrome && $request->mode === RenderMode::Editor)
            ? sprintf(
                'data-block="%s" data-block-type="section.%s" data-section-id="%s" data-section-type="%s"',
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

        $context = $env->newRenderContext(
            staticData: array_merge($sharedDrops, [
                'section' => $sectionDrop,
            ]),
        );
        $context->setRegister('theme_digest', $request->themeDigest);
        $context->setRegister('font_catalogue', (array) config('pagekit-studio.fonts', []));

        $context->setRegister('render_platform_block', function (string $blockType, RenderContext $ctx) use ($sanitizedSettings, $request): string {
            return $this->platformBlocks->render($blockType, $sanitizedSettings, $request->context, $request->mode);
        });

        $context->setRegister('render_block', function (BlockDrop $block, SectionDrop $section) use ($env, $package, $sharedDrops, $request): string {
            $blockTemplatePath = "blocks/{$block->type}/web.liquid";
            $blockTemplate = $package->files[$blockTemplatePath] ?? null;

            if (! is_string($blockTemplate)) {
                return '';
            }

            $blockContext = $env->newRenderContext(
                staticData: array_merge($sharedDrops, [
                    'section' => $section,
                    'block' => $block,
                ]),
            );
            $blockContext->setRegister('theme_digest', $request->themeDigest);
            $blockContext->setRegister('font_catalogue', (array) config('pagekit-studio.fonts', []));

            return $env->parseString($blockTemplate)->render($blockContext);
        });

        $html = $env->parseString($sectionPackage['web'])->render($context);
        $css = is_string($sectionPackage['style'] ?? null) ? $sectionPackage['style'] : '';

        return new RenderedSection(
            sectionId: $sectionId,
            type: $type,
            html: $html,
            css: $css,
            warnings: $warnings,
        );
    }

    /**
     * @param  array<string, mixed>  $resolvedTokens
     * @return array<string, mixed>
     */
    private function buildSharedDrops(RenderRequest $request, array $resolvedTokens): array
    {
        $workspaceData = is_array($request->context['workspace'] ?? null) ? $request->context['workspace'] : [];
        $productData = is_array($request->context['product'] ?? null) ? $request->context['product'] : null;
        $memberData = is_array($request->context['member'] ?? null) ? $request->context['member'] : null;

        $drops = [
            'workspace' => WorkspaceDrop::fromArray($workspaceData),
            'document' => new DocumentDrop(
                id: is_string($request->context['document_id'] ?? null) ? $request->context['document_id'] : '',
                title: is_string($request->context['title'] ?? null) ? $request->context['title'] : '',
                kind: is_string($request->document['kind'] ?? null) ? $request->document['kind'] : 'page',
                channel: $request->channel->value,
                layout: is_string($request->document['layout'] ?? null) ? $request->document['layout'] : 'page',
            ),
            'theme' => new ThemeDrop(
                id: $request->themeId,
                version: $request->themeVersion,
                digest: $request->themeDigest,
                settings: $resolvedTokens,
            ),
        ];

        if ($productData !== null) {
            $drops['product'] = ProductDrop::fromArray($productData);
        }

        if ($memberData !== null) {
            $drops['member'] = MemberDrop::fromArray($memberData);
        }

        return $drops;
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
    private function sanitizeBlockSettings(array $settings, array $schema, string $blockType): array
    {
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
    private function hydrateSettingsDrops(array $settings, array $defs, array $palette, string $requestPath): array
    {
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
                $drop = ColorDrop::fromValue($value, $palette);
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

        return $this->hydrateSettingsDrops($settings, $defs, $palette, $requestPath);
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

    /**
     * Base CSS for platform-owned blocks, consuming --yp-* design tokens exclusively.
     */
    private function platformBaseCss(): string
    {
        return <<<'CSS'
.yp-platform-block {
  font-family: var(--yp-font-body, Inter, system-ui, sans-serif);
  color: var(--yp-color-text, #0f172a);
}
.yp-platform-field {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  margin-bottom: 1rem;
}
.yp-platform-field label {
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--yp-color-text, #0f172a);
}
.yp-platform-field input {
  padding: 0.625rem 0.75rem;
  border: 1px solid var(--yp-color-border, #e2e8f0);
  border-radius: var(--yp-radius-md, 8px);
  background-color: var(--yp-color-bg, #ffffff);
  color: var(--yp-color-text, #0f172a);
}
.yp-platform-cookie-consent {
  position: fixed;
  inset-inline: 1rem;
  bottom: 1rem;
  max-width: 42rem;
  margin-inline: auto;
  padding: 1rem 1.25rem;
  background-color: var(--yp-color-surface, #f8fafc);
  border: 1px solid var(--yp-color-border, #e2e8f0);
  border-radius: var(--yp-radius-card, 12px);
  box-shadow: var(--yp-shadow-md, 0 4px 16px rgba(15, 23, 42, 0.06));
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
}
CSS;
    }
}
