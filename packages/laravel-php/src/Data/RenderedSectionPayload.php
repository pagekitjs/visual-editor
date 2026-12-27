<?php

namespace PagekitStudio\Data;

final readonly class RenderedSectionPayload
{
    /**
     * @param  list<string>  $js
     * @param  array<string, string>  $styles  Per-component CSS or `<link>` entries (sections & used blocks)
     */
    public function __construct(
        public string $sectionId,
        public string $type,
        public string $html,
        public string $css = '',
        public array $js = [],
        public array $styles = [],
    ) {}
}
