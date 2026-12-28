<?php

namespace PagekitStudio\Data;

use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Enums\RenderMode;

readonly class RenderRequest
{
    /**
     * @param  array<string, mixed>  $themeSettingsSchema
     * @param  array<string, mixed>  $page
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     * @param  array<string, array<string, mixed>>  $regions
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
        public array $regions = [],
        public ?TenantContext $tenant = null,
    ) {}
}
