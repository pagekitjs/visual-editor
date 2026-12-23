<?php

namespace PagekitStudio\Laravel\Data;

readonly class RenderResult
{
    /**
     * @param  array{title: string, meta: array<int, array<string, string>>, preload: array<int, string>}  $head
     * @param  array<int, string>  $warnings
     * @param  array<string, string>  $sections
     */
    public function __construct(
        public string $html,
        public array $head,
        public array $warnings = [],
        public array $sections = [],
        public ?string $text = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'html' => $this->html,
            'head' => $this->head,
            'warnings' => $this->warnings,
            'sections' => $this->sections,
            'text' => $this->text,
        ];
    }
}
