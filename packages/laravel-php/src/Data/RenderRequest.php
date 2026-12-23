<?php

namespace PagekitStudio\Laravel\Data;

use PagekitStudio\Laravel\Enums\DocumentChannel;
use PagekitStudio\Laravel\Enums\RenderMode;

readonly class RenderRequest
{
    /**
     * @param  array<string, mixed>  $themeSettingsSchema
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public DocumentChannel $channel,
        public RenderMode $mode,
        public string $themeId,
        public string $themeVersion,
        public string $themeDigest,
        public string $themeFilesPath,
        public array $themeSettingsSchema,
        public array $document,
        public array $settings = [],
        public array $context = [],
        public ?string $cspNonce = null,
    ) {}
}
