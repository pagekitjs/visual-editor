<?php

namespace PagekitStudio\Data;

/**
 * Identifies the active theme resolved for a tenant/page by `ThemeResolver`.
 */
final readonly class ActiveTheme
{
    public function __construct(
        public string $themeId,
        public string $version,
        public string $filesPath,
        public ?string $digest = null,
    ) {}
}
