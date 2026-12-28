<?php

namespace PagekitStudio\Rendering;

use PagekitStudio\Assets\AssetCollector;
use PagekitStudio\Assets\ScriptAsset;
use PagekitStudio\Assets\StyleAsset;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\ThemePackage;

/**
 * Resolves theme-level, section-level, and block-level CSS/JS assets into an `AssetCollector`.
 */
final class ComponentAssetLoader
{
    public function collectGlobal(ThemePackage $package, RenderRequest $request, AssetCollector $collector): void
    {
        $manifest = $package->themeManifest();

        foreach ($manifest->assetStyles as $entry) {
            $asset = $this->resolveStyle('theme:style:'.$entry['src'], $entry, $manifest->assetDelivery, AssetCollector::PRIORITY_GLOBAL, $package, $request);

            if ($asset !== null) {
                $collector->addStyle($asset);
            }
        }

        foreach ($manifest->assetScripts as $entry) {
            $asset = $this->resolveScript('theme:script:'.$entry['src'], $entry, $manifest->assetDelivery, AssetCollector::PRIORITY_GLOBAL, $package, $request);

            if ($asset !== null) {
                $collector->addScript($asset);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $sectionPackage
     * @param  array<string, mixed>  $schema
     */
    public function collectSection(
        string $sectionType,
        array $sectionPackage,
        array $schema,
        RenderRun $run,
        AssetCollector $sectionCollector,
        ?AssetCollector $pageCollector = null,
    ): void {
        $this->addInlineComponentAssets(
            id: "section:{$sectionType}",
            css: is_string($sectionPackage['style'] ?? null) ? $sectionPackage['style'] : null,
            js: is_string($sectionPackage['script'] ?? null) ? $sectionPackage['script'] : null,
            sectionCollector: $sectionCollector,
            pageCollector: $pageCollector,
        );

        $this->collectSchemaAssets("section:{$sectionType}", $schema, $run->package, $run->request, $sectionCollector, $pageCollector);
    }

    public function collectBlock(
        string $blockType,
        RenderRun $run,
        AssetCollector $sectionCollector,
        ?AssetCollector $pageCollector = null,
    ): void {
        $compiled = $run->compiled;
        $package = $run->package;

        $this->addInlineComponentAssets(
            id: "block:{$blockType}",
            css: $compiled?->blocks[$blockType]['style'] ?? $package->files["blocks/{$blockType}/style.css"] ?? null,
            js: $compiled?->blocks[$blockType]['script'] ?? $package->files["blocks/{$blockType}/script.js"] ?? null,
            sectionCollector: $sectionCollector,
            pageCollector: $pageCollector,
        );

        $blockSchema = is_array($compiled?->blocks[$blockType]['schema'] ?? null)
            ? $compiled->blocks[$blockType]['schema']
            : [];
        $this->collectSchemaAssets("block:{$blockType}", $blockSchema, $package, $run->request, $sectionCollector, $pageCollector);
    }

    private function addInlineComponentAssets(
        string $id,
        ?string $css,
        ?string $js,
        AssetCollector $sectionCollector,
        ?AssetCollector $pageCollector,
    ): void {
        if ($css !== null && trim($css) !== '') {
            $asset = StyleAsset::inline($id, trim($css), priority: AssetCollector::PRIORITY_COMPONENT);
            $sectionCollector->addStyle($asset);
            $pageCollector?->addStyle($asset);
        }

        if ($js !== null && trim($js) !== '') {
            $asset = ScriptAsset::inline($id, trim($js), priority: AssetCollector::PRIORITY_COMPONENT);
            $sectionCollector->addScript($asset);
            $pageCollector?->addScript($asset);
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function collectSchemaAssets(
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

        foreach ((array) ($assets['styles'] ?? []) as $rawEntry) {
            $entry = is_string($rawEntry) ? ['src' => $rawEntry] : (is_array($rawEntry) ? $rawEntry : []);
            $src = is_string($entry['src'] ?? null) ? trim($entry['src']) : '';

            if ($src === '') {
                continue;
            }

            $asset = $this->resolveStyle("{$ownerPrefix}:style:{$src}", $entry, $defaultDelivery, AssetCollector::PRIORITY_COMPONENT, $package, $request);

            if ($asset !== null) {
                $sectionCollector->addStyle($asset);
                $pageCollector?->addStyle($asset);
            }
        }

        foreach ((array) ($assets['scripts'] ?? []) as $rawEntry) {
            $entry = is_string($rawEntry) ? ['src' => $rawEntry] : (is_array($rawEntry) ? $rawEntry : []);
            $src = is_string($entry['src'] ?? null) ? trim($entry['src']) : '';

            if ($src === '') {
                continue;
            }

            $asset = $this->resolveScript("{$ownerPrefix}:script:{$src}", $entry, $defaultDelivery, AssetCollector::PRIORITY_COMPONENT, $package, $request);

            if ($asset !== null) {
                $sectionCollector->addScript($asset);
                $pageCollector?->addScript($asset);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  'link'|'inline'  $defaultDelivery
     */
    private function resolveStyle(string $id, array $entry, string $defaultDelivery, int $priority, ThemePackage $package, RenderRequest $request): ?StyleAsset
    {
        $normalized = ltrim(str_replace('\\', '/', trim((string) ($entry['src'] ?? ''))), '/');

        if ($normalized === '') {
            return null;
        }

        $delivery = ($entry['delivery'] ?? null) === 'inline' || ($entry['delivery'] ?? null) === 'link' ? $entry['delivery'] : $defaultDelivery;
        $media = is_string($entry['media'] ?? null) ? $entry['media'] : null;

        if ($delivery === 'inline') {
            $contents = $package->files[$normalized] ?? $package->files["assets/{$normalized}"] ?? null;

            return is_string($contents) && trim($contents) !== '' ? StyleAsset::inline($id, $contents, $media, $priority) : null;
        }

        return StyleAsset::link($id, $this->themeAssetUrl($normalized, $request), $media, $priority);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  'link'|'inline'  $defaultDelivery
     */
    private function resolveScript(string $id, array $entry, string $defaultDelivery, int $priority, ThemePackage $package, RenderRequest $request): ?ScriptAsset
    {
        $normalized = ltrim(str_replace('\\', '/', trim((string) ($entry['src'] ?? ''))), '/');

        if ($normalized === '') {
            return null;
        }

        $delivery = ($entry['delivery'] ?? null) === 'inline' || ($entry['delivery'] ?? null) === 'link' ? $entry['delivery'] : $defaultDelivery;
        $defer = is_bool($entry['defer'] ?? null) ? $entry['defer'] : true;
        $async = is_bool($entry['async'] ?? null) ? $entry['async'] : false;
        $module = is_bool($entry['module'] ?? null) ? $entry['module'] : false;

        if ($delivery === 'inline') {
            $contents = $package->files[$normalized] ?? $package->files["assets/{$normalized}"] ?? null;

            return is_string($contents) && trim($contents) !== '' ? ScriptAsset::inline($id, $contents, $module, $priority) : null;
        }

        return ScriptAsset::link($id, $this->themeAssetUrl($normalized, $request), $defer, $async, $module, $priority);
    }

    private function themeAssetUrl(string $path, RenderRequest $request): string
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
