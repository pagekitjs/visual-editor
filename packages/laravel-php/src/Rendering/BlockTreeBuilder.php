<?php

namespace PagekitStudio\Rendering;

use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Liquid\Drops\BlockDrop;
use PagekitStudio\Pages\PageSchema;
use PagekitStudio\Pages\UrlSettingValidator;

/**
 * Recursively hydrates `BlockDrop[]` trees up to `PageSchema::MAX_BLOCK_DEPTH`
 * and formats editor selection attributes without Laravel helpers.
 */
final class BlockTreeBuilder
{
    public function __construct(
        private readonly SettingsHydrator $hydrator,
        private readonly UrlSettingValidator $urlValidator = new UrlSettingValidator,
    ) {}

    /**
     * @param  array<string, mixed>  $containerData
     * @param  array<string, mixed>  $sectionSchema
     * @param  array<string, mixed>  $scope
     * @return list<BlockDrop>
     */
    public function build(
        RenderRun $run,
        array $containerData,
        string $sectionId,
        array $sectionSchema,
        array $scope,
        int $depth = 1,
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

            $blockType = is_string($blockData['type'] ?? null) ? $blockData['type'] : '';
            $rawSettings = is_array($blockData['settings'] ?? null) ? $blockData['settings'] : [];
            $defs = $this->hydrator->blockSettingDefinitions($blockType, $sectionSchema, $run->compiled, $run->package);

            $hydratedSettings = $this->hydrator->hydrate(
                $rawSettings,
                $defs,
                $scope,
                $run->hydrationContext,
            );

            if ($blockType === 'menu' && ! array_key_exists('menu_handle', $rawSettings)) {
                $hydratedSettings = $this->applyLegacyMenuFallback($hydratedSettings, $rawSettings, $run->hydrationContext);
            }

            $blockSchema = is_array($run->compiled?->blocks[$blockType]['schema'] ?? null)
                ? $run->compiled->blocks[$blockType]['schema']
                : [];
            $childScope = $this->hydrator->resolveProvides($blockSchema, $hydratedSettings, $scope);

            $nestedDrops = $this->build(
                run: $run,
                containerData: $blockData,
                sectionId: $sectionId,
                sectionSchema: $sectionSchema,
                scope: $childScope,
                depth: $depth + 1,
            );

            $drops[] = new BlockDrop(
                id: $blockId,
                type: $blockType,
                settings: $hydratedSettings,
                disabled: $isDisabled,
                editor_attributes: $this->blockEditorAttributes($sectionId, $blockId, $blockType, $isStatic, $run->request->mode),
                blocks: $nestedDrops,
                static: $isStatic,
            );
        }

        return $drops;
    }

    public function sectionEditorAttributes(string $sectionId, string $sectionType, RenderMode $mode): string
    {
        if ($mode !== RenderMode::Editor) {
            return '';
        }

        return sprintf(
            'data-block="%s" data-block-type="section:%s" data-section-id="%s" data-section-type="%s"',
            $this->escape($sectionId),
            $this->escape($sectionType),
            $this->escape($sectionId),
            $this->escape($sectionType),
        );
    }

    public function blockEditorAttributes(
        string $sectionId,
        string $blockId,
        string $blockType,
        bool $isStatic,
        RenderMode $mode,
    ): string {
        if ($mode !== RenderMode::Editor) {
            return '';
        }

        $isUuid = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $blockId) === 1;
        $dataBlock = $isUuid ? $blockId : "{$sectionId}.{$blockId}";
        $staticAttr = $isStatic ? ' data-block-static="true"' : '';

        return sprintf(
            'data-block="%s" data-block-id="%s" data-block-type="%s"%s',
            $this->escape($dataBlock),
            $this->escape($blockId),
            $this->escape($blockType),
            $staticAttr,
        );
    }

    /**
     * Preserve navigation for saved regions persisted under the legacy `menu` / `fallback_links`
     * settings shape when `menu_handle` is absent (never overrides an explicitly empty `menu_handle: []`).
     *
     * @param  array<string, mixed>  $hydratedSettings
     * @param  array<string, mixed>  $rawSettings
     * @return array<string, mixed>
     */
    private function applyLegacyMenuFallback(
        array $hydratedSettings,
        array $rawSettings,
        HydrationContext $context,
    ): array {
        $legacyHandle = is_string($rawSettings['menu'] ?? null) ? trim($rawSettings['menu']) : '';

        if ($legacyHandle !== '') {
            $links = DynamicSourceRegistry::menuItemsToList($context->resolveMenu($legacyHandle)->links);

            if ($links !== []) {
                $hydratedSettings['menu_handle'] = $links;

                return $hydratedSettings;
            }
        }

        $fallbackLines = is_string($hydratedSettings['fallback_links'] ?? null) ? trim($hydratedSettings['fallback_links']) : '';

        if ($fallbackLines === '') {
            return $hydratedSettings;
        }

        $items = [];

        foreach (preg_split('/\r\n|\r|\n/', $fallbackLines) ?: [] as $row) {
            $parts = explode('|', $row, 2);
            $label = trim($parts[0]);
            $url = isset($parts[1]) ? trim($parts[1]) : '#';

            if ($label === '') {
                continue;
            }

            if ($url === '' || ! $this->urlValidator->isValid($url)) {
                $url = '#';
            }

            $items[] = [
                'label' => $label,
                'url' => $url,
            ];
        }

        if ($items !== []) {
            $hydratedSettings['menu_handle'] = $items;
        }

        return $hydratedSettings;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
