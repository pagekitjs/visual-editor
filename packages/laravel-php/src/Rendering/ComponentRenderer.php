<?php

namespace PagekitStudio\Rendering;

use Closure;
use Keepsuit\Liquid\Render\RenderContext;
use PagekitStudio\Assets\AssetCollector;
use PagekitStudio\Data\RenderedSection;
use PagekitStudio\Liquid\Drops\BlockDrop;
use PagekitStudio\Liquid\Drops\SectionDrop;
use PagekitStudio\Liquid\HostBlockRegistry;

/**
 * Renders individual sections, nested blocks, static blocks, and `{% host_block %}`
 * instances using `TemplateCache` and collecting per-component assets on demand (P6).
 */
final class ComponentRenderer
{
    public function __construct(
        private readonly SettingsHydrator $hydrator,
        private readonly BlockTreeBuilder $blockTree,
        private readonly ComponentAssetLoader $assetLoader,
        private readonly HostBlockRegistry $hostBlocks = new HostBlockRegistry,
    ) {}

    /**
     * @param  array<string, mixed>  $sectionData
     */
    public function renderSection(
        RenderRun $run,
        string $sectionId,
        array $sectionData,
        ?AssetCollector $pageCollector = null,
    ): RenderedSection {
        $sectionCollector = new AssetCollector;
        $type = is_string($sectionData['type'] ?? null) ? $sectionData['type'] : '';
        $sectionPackage = $run->package->sections[$type] ?? null;

        if ($sectionPackage === null || ! is_string($sectionPackage['web'] ?? null)) {
            return new RenderedSection(
                sectionId: $sectionId,
                type: $type,
                html: '',
                css: '',
                warnings: ["Section type '{$type}' has no web.liquid template in theme."],
            );
        }

        $schema = is_array($run->compiled?->sections[$type]['schema'] ?? null)
            ? $run->compiled->sections[$type]['schema']
            : (is_array($sectionPackage['schema'] ?? null) ? $sectionPackage['schema'] : []);

        $rawSettings = is_array($sectionData['settings'] ?? null) ? $sectionData['settings'] : [];
        $hydratedSettings = $this->hydrator->hydrate(
            $rawSettings,
            is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
            $run->sharedDrops,
            $run->hydrationContext,
        );
        $childScope = $this->hydrator->resolveProvides($schema, $hydratedSettings, $run->sharedDrops);
        $blockDrops = $this->blockTree->build($run, $sectionData, $sectionId, $schema, $childScope);

        $sectionDrop = new SectionDrop(
            id: $sectionId,
            type: $type,
            settings: $hydratedSettings,
            blocks: $blockDrops,
            disabled: false,
            editor_attributes: $this->blockTree->sectionEditorAttributes($sectionId, $type, $run->request->mode),
        );

        $renderBlockFn = null;
        $renderStaticBlockFn = null;

        $renderBlockFn = function (BlockDrop $block, SectionDrop $section, ?array $extraScope = null) use (
            $run, $sectionCollector, $pageCollector, &$renderBlockFn, &$renderStaticBlockFn,
        ): string {
            $blockTemplatePath = "blocks/{$block->type}/web.liquid";
            $blockTemplate = $run->package->files[$blockTemplatePath] ?? null;

            if (! is_string($blockTemplate)) {
                return '';
            }

            $this->assetLoader->collectBlock($block->type, $run, $sectionCollector, $pageCollector);

            $blockContext = $this->newContext($run, array_merge($extraScope ?? [], ['section' => $section, 'block' => $block]));
            $blockContext->setRegister('render_block', $renderBlockFn);
            $blockContext->setRegister('render_static_block', $renderStaticBlockFn);
            $blockContext->setRegister('render_host_block', $this->hostBlockCallback($block->settings, $run, $sectionCollector, $pageCollector));

            return $run->templateCache->parse($run->env, $run->package->digest, $blockTemplatePath, $blockTemplate)->render($blockContext);
        };

        $renderStaticBlockFn = function (string $blockType, string $blockId, array $extraContext, RenderContext $callerContext) use (
            $run, $sectionId, $sectionData, $schema, $childScope, $sectionDrop, &$renderBlockFn,
        ): string {
            $drop = $this->resolveStaticBlockDrop($run, $sectionId, $sectionData, $schema, $childScope, $sectionDrop, $blockType, $blockId, $extraContext, $callerContext);

            return $drop !== null ? $renderBlockFn($drop, $sectionDrop, $extraContext) : '';
        };

        $context = $this->newContext($run, ['section' => $sectionDrop]);
        $context->setRegister('render_host_block', $this->hostBlockCallback($hydratedSettings, $run, $sectionCollector, $pageCollector));
        $context->setRegister('render_block', $renderBlockFn);
        $context->setRegister('render_static_block', $renderStaticBlockFn);

        $this->assetLoader->collectSection($type, $sectionPackage, $schema, $run, $sectionCollector, $pageCollector);

        $html = $run->templateCache
            ->parse($run->env, $run->package->digest, "sections/{$type}/web.liquid", $sectionPackage['web'])
            ->render($context);

        return new RenderedSection(
            sectionId: $sectionId,
            type: $type,
            html: $html,
            css: is_string($sectionPackage['style'] ?? null) ? $sectionPackage['style'] : '',
            warnings: [],
            styles: $sectionCollector->toComponentStyleMap(),
            scripts: $sectionCollector->toComponentScripts(),
        );
    }

    /**
     * @param  array<string, mixed>  $sectionData
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $childScope
     * @param  array<string, mixed>  $extraContext
     */
    private function resolveStaticBlockDrop(
        RenderRun $run,
        string $sectionId,
        array $sectionData,
        array $schema,
        array $childScope,
        SectionDrop $sectionDrop,
        string $blockType,
        string $blockId,
        array $extraContext,
        RenderContext $callerContext,
    ): ?BlockDrop {
        $activeBlock = $callerContext->get('block');
        $searchList = $activeBlock instanceof BlockDrop ? $activeBlock->blocks : $sectionDrop->blocks;

        foreach ($searchList as $candidate) {
            if ($candidate->id === $blockId) {
                return $candidate->disabled ? null : $candidate;
            }
        }

        $persisted = is_array($sectionData['blocks'][$blockId] ?? null) ? $sectionData['blocks'][$blockId] : [];
        $rawBlockSettings = is_array($persisted['settings'] ?? null)
            ? $persisted['settings']
            : $this->hydrator->defaultBlockSettings($blockType, $schema, $run->compiled, $run->package);

        $defs = $this->hydrator->blockSettingDefinitions($blockType, $schema, $run->compiled, $run->package);
        $hydrated = $this->hydrator->hydrate($rawBlockSettings, $defs, array_merge($childScope, $extraContext), $run->hydrationContext);

        return new BlockDrop(
            id: $blockId,
            type: $blockType,
            settings: $hydrated,
            disabled: false,
            editor_attributes: $this->blockTree->blockEditorAttributes($sectionId, $blockId, $blockType, true, $run->request->mode),
            blocks: [],
            static: true,
        );
    }

    /**
     * @param  array<string, mixed>  $extraData
     */
    private function newContext(RenderRun $run, array $extraData): RenderContext
    {
        $context = $run->env->newRenderContext(staticData: array_merge($run->sharedDrops, $extraData));

        foreach ($run->baseRegisters as $regKey => $regVal) {
            $context->setRegister($regKey, $regVal);
        }

        return $context;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function hostBlockCallback(
        array $settings,
        RenderRun $run,
        AssetCollector $sectionCollector,
        ?AssetCollector $pageCollector,
    ): Closure {
        return function (string $blockType) use ($settings, $run, $sectionCollector, $pageCollector): string {
            $html = $this->hostBlocks->render($blockType, $settings, $run->request, $sectionCollector);

            if ($pageCollector !== null && $this->hostBlocks->has($blockType)) {
                $block = $this->hostBlocks->get($blockType);

                if ($block !== null) {
                    $pageCollector->addAssets($block->assets($run->request));
                }
            }

            return $html;
        };
    }
}
