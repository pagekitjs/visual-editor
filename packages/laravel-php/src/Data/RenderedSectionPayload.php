<?php

namespace PagekitStudio\Laravel\Data;

final readonly class RenderedSectionPayload
{
    /**
     * @param  array<int, string>  $js
     */
    public function __construct(
        public string $sectionId,
        public string $type,
        public string $html,
        public string $css = '',
        public array $js = [],
    ) {}
}
