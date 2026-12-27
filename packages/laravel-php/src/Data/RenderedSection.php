<?php

namespace PagekitStudio\Data;

readonly class RenderedSection
{
    /**
     * @param  array<int, string>  $warnings
     * @param  array<string, string>  $styles  Component CSS/link entries keyed by asset ID (section + used blocks)
     * @param  list<string>  $scripts  Component scripts collected for this section and its used blocks
     */
    public function __construct(
        public string $sectionId,
        public string $type,
        public string $html,
        public string $css = '',
        public array $warnings = [],
        public array $styles = [],
        public array $scripts = [],
    ) {}

    /**
     * @return array{
     *     section_id: string,
     *     type: string,
     *     html: string,
     *     css: string,
     *     warnings: array<int, string>,
     *     styles: array<string, string>,
     *     scripts: list<string>,
     * }
     */
    public function toArray(): array
    {
        return [
            'section_id' => $this->sectionId,
            'type' => $this->type,
            'html' => $this->html,
            'css' => $this->css,
            'warnings' => $this->warnings,
            'styles' => $this->styles,
            'scripts' => $this->scripts,
        ];
    }
}
