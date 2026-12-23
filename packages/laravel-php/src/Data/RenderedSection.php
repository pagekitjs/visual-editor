<?php

namespace PagekitStudio\Laravel\Data;

readonly class RenderedSection
{
    /**
     * @param  array<int, string>  $warnings
     */
    public function __construct(
        public string $sectionId,
        public string $type,
        public string $html,
        public string $css = '',
        public array $warnings = [],
    ) {}

    /**
     * @return array{section_id: string, type: string, html: string, css: string, warnings: array<int, string>}
     */
    public function toArray(): array
    {
        return [
            'section_id' => $this->sectionId,
            'type' => $this->type,
            'html' => $this->html,
            'css' => $this->css,
            'warnings' => $this->warnings,
        ];
    }
}
