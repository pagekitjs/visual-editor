<?php

namespace PagekitStudio\Laravel\Data;

use PagekitStudio\Laravel\Enums\RenderMode;

readonly class RenderRequest
{
    /**
     * @param  array<string, mixed>  $themeSettingsSchema
     * @param  array<string, mixed>  $page
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public RenderMode $mode,
        public string $themeId,
        public string $themeVersion,
        public string $themeDigest,
        public string $themeFilesPath,
        public array $themeSettingsSchema,
        public array $page,
        public array $settings = [],
        public array $context = [],
        public ?string $cspNonce = null,
    ) {}
}
