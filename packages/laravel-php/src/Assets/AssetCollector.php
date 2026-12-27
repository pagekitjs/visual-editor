<?php

namespace PagekitStudio\Assets;

/**
 * Deduplicates, orders, sanitizes, and renders stylesheet, script, and head-tag assets
 * collected during a single page or section render.
 */
final class AssetCollector
{
    public const PRIORITY_GLOBAL = 10;

    public const PRIORITY_COMPONENT = 50;

    public const PRIORITY_CONTRIBUTOR = 80;

    /** @var array<string, array{order: int, asset: StyleAsset}> */
    private array $styles = [];

    /** @var array<string, array{order: int, asset: ScriptAsset}> */
    private array $scripts = [];

    /** @var array<string, string> */
    private array $headTags = [];

    private int $sequence = 0;

    public function addStyle(StyleAsset $style): void
    {
        if (isset($this->styles[$style->id])) {
            return;
        }

        $this->styles[$style->id] = [
            'order' => $this->sequence++,
            'asset' => $style,
        ];
    }

    public function addScript(ScriptAsset $script): void
    {
        if (isset($this->scripts[$script->id])) {
            return;
        }

        $this->scripts[$script->id] = [
            'order' => $this->sequence++,
            'asset' => $script,
        ];
    }

    public function addHeadTag(string $html): void
    {
        $trimmed = trim($html);

        if ($trimmed === '') {
            return;
        }

        $this->headTags[sha1($trimmed)] = $trimmed;
    }

    public function addAssets(Assets $assets): void
    {
        foreach ($assets->styles as $style) {
            $this->addStyle($style);
        }

        foreach ($assets->scripts as $script) {
            $this->addScript($script);
        }

        foreach ($assets->headTags as $tag) {
            $this->addHeadTag($tag);
        }
    }

    /**
     * @return list<StyleAsset>
     */
    public function styles(): array
    {
        $entries = array_values($this->styles);
        usort($entries, static fn (array $a, array $b): int => $a['asset']->priority <=> $b['asset']->priority ?: $a['order'] <=> $b['order']);

        return array_map(static fn (array $entry): StyleAsset => $entry['asset'], $entries);
    }

    /**
     * @return list<ScriptAsset>
     */
    public function scripts(): array
    {
        $entries = array_values($this->scripts);
        usort($entries, static fn (array $a, array $b): int => $a['asset']->priority <=> $b['asset']->priority ?: $a['order'] <=> $b['order']);

        return array_map(static fn (array $entry): ScriptAsset => $entry['asset'], $entries);
    }

    /**
     * Render `{{ content_for_header }}`:
     * 1. Global stylesheets (priority < PRIORITY_COMPONENT)
     * 2. Canonical theme tokens `<style id="{$tokensStyleId}">` (when non-empty)
     * 3. Component & contributor stylesheets (priority >= PRIORITY_COMPONENT)
     * 4. Contributor head tags
     */
    public function renderHeader(
        ?string $cspNonce = null,
        ?string $tokensCss = null,
        string $tokensStyleId = 'studio-theme-tokens',
    ): string {
        $nonceAttr = $cspNonce !== null && $cspNonce !== ''
            ? ' nonce="'.$this->escapeAttr($cspNonce).'"'
            : '';

        $globalStyles = [];
        $componentStyles = [];

        foreach ($this->styles() as $style) {
            $rendered = $this->renderStyleTag($style, $nonceAttr);

            if ($rendered === '') {
                continue;
            }

            if ($style->priority < self::PRIORITY_COMPONENT) {
                $globalStyles[] = $rendered;
            } else {
                $componentStyles[] = $rendered;
            }
        }

        $parts = $globalStyles;

        if ($tokensCss !== null && trim($tokensCss) !== '') {
            $safeTokensCss = $this->sanitizeInlineCss($tokensCss);
            $safeId = $this->sanitizeDomId($tokensStyleId, 'studio-theme-tokens');
            $parts[] = "<style id=\"{$safeId}\"{$nonceAttr}>\n{$safeTokensCss}\n</style>";
        }

        array_push($parts, ...$componentStyles);
        array_push($parts, ...array_values($this->headTags));

        return implode("\n", $parts);
    }

    /**
     * Render `{{ content_for_footer }}` scripts with CSP nonce support.
     */
    public function renderFooter(?string $cspNonce = null): string
    {
        $nonceAttr = $cspNonce !== null && $cspNonce !== ''
            ? ' nonce="'.$this->escapeAttr($cspNonce).'"'
            : '';

        $parts = [];

        foreach ($this->scripts() as $script) {
            $rendered = $this->renderScriptTag($script, $nonceAttr);

            if ($rendered !== '') {
                $parts[] = $rendered;
            }
        }

        return implode("\n", $parts);
    }

    /**
     * Export collected component stylesheets as a `key => raw CSS or <link>` map
     * for live morphdom section-effect updates.
     *
     * @return array<string, string>
     */
    public function toComponentStyleMap(): array
    {
        $out = [];

        foreach ($this->styles() as $style) {
            if ($style->priority < self::PRIORITY_COMPONENT) {
                continue;
            }

            if ($style->delivery === 'inline' && $style->inline !== null && trim($style->inline) !== '') {
                $out[$style->id] = $this->sanitizeInlineCss($style->inline);
            } elseif ($style->src !== null && trim($style->src) !== '') {
                $out[$style->id] = $this->renderStyleTag($style, '');
            }
        }

        return $out;
    }

    /**
     * Export collected component scripts for live morphdom section-effect updates.
     *
     * @return list<string>
     */
    public function toComponentScripts(): array
    {
        $out = [];

        foreach ($this->scripts() as $script) {
            if ($script->priority < self::PRIORITY_COMPONENT) {
                continue;
            }

            if ($script->delivery === 'inline' && $script->inline !== null && trim($script->inline) !== '') {
                $out[] = $this->sanitizeInlineJs($script->inline);
            } elseif ($script->src !== null && trim($script->src) !== '') {
                $out[] = $this->renderScriptTag($script, '');
            }
        }

        return $out;
    }

    private function renderStyleTag(StyleAsset $style, string $nonceAttr): string
    {
        $mediaAttr = $style->media !== null && $style->media !== ''
            ? ' media="'.$this->escapeAttr($style->media).'"'
            : '';

        if ($style->delivery === 'inline' && $style->inline !== null) {
            $css = $this->sanitizeInlineCss($style->inline);

            if ($css === '') {
                return '';
            }

            $idAttr = ' data-asset-id="'.$this->escapeAttr($style->id).'"';

            return "<style{$idAttr}{$mediaAttr}{$nonceAttr}>\n{$css}\n</style>";
        }

        if ($style->src === null || trim($style->src) === '') {
            return '';
        }

        $href = $this->escapeAttr(trim($style->src));

        return "<link rel=\"stylesheet\" href=\"{$href}\"{$mediaAttr}>";
    }

    private function renderScriptTag(ScriptAsset $script, string $nonceAttr): string
    {
        $typeAttr = $script->module ? ' type="module"' : '';

        if ($script->delivery === 'inline' && $script->inline !== null) {
            $js = $this->sanitizeInlineJs($script->inline);

            if ($js === '') {
                return '';
            }

            $idAttr = ' data-asset-id="'.$this->escapeAttr($script->id).'"';

            return "<script{$idAttr}{$typeAttr}{$nonceAttr}>\n{$js}\n</script>";
        }

        if ($script->src === null || trim($script->src) === '') {
            return '';
        }

        $src = $this->escapeAttr(trim($script->src));
        $deferAttr = $script->defer && ! $script->module ? ' defer' : '';
        $asyncAttr = $script->async ? ' async' : '';

        return "<script{$typeAttr}{$nonceAttr} src=\"{$src}\"{$deferAttr}{$asyncAttr}></script>";
    }

    private function sanitizeInlineCss(string $css): string
    {
        return trim((string) preg_replace('/<\s*\/\s*style\b[^>]*>/i', '', $css));
    }

    private function sanitizeInlineJs(string $js): string
    {
        return trim((string) preg_replace('/<\s*\/\s*script\b[^>]*>/i', '', $js));
    }

    private function sanitizeDomId(string $id, string $fallback): string
    {
        $cleaned = preg_replace('/[^a-zA-Z0-9_-]/', '-', $id) ?? '';

        return $cleaned !== '' ? $cleaned : $fallback;
    }

    private function escapeAttr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
