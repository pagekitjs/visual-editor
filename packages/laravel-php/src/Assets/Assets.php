<?php

namespace PagekitStudio\Assets;

/**
 * Immutable bundle of styles, scripts, and head tags returned by an `AssetContributor` or `HostBlock`.
 */
final readonly class Assets
{
    /**
     * @param  list<StyleAsset>  $styles
     * @param  list<ScriptAsset>  $scripts
     * @param  list<string>  $headTags
     */
    public function __construct(
        public array $styles = [],
        public array $scripts = [],
        public array $headTags = [],
    ) {}

    public static function empty(): self
    {
        return new self;
    }

    public function withStyle(StyleAsset $style): self
    {
        return new self(
            styles: [...$this->styles, $style],
            scripts: $this->scripts,
            headTags: $this->headTags,
        );
    }

    public function withScript(ScriptAsset $script): self
    {
        return new self(
            styles: $this->styles,
            scripts: [...$this->scripts, $script],
            headTags: $this->headTags,
        );
    }

    public function withHeadTag(string $html): self
    {
        return new self(
            styles: $this->styles,
            scripts: $this->scripts,
            headTags: [...$this->headTags, $html],
        );
    }

    public function merge(self $other): self
    {
        return new self(
            styles: [...$this->styles, ...$other->styles],
            scripts: [...$this->scripts, ...$other->scripts],
            headTags: [...$this->headTags, ...$other->headTags],
        );
    }
}
