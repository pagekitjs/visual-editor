<?php

namespace PagekitStudio\Laravel\Contracts;

use PagekitStudio\Laravel\Enums\RenderMode;

interface PlatformBlockRenderer
{
    /**
     * The canonical platform block identifier (e.g., checkout, form, feed, countdown, cookie_consent).
     */
    public function type(): string;

    /**
     * Render the platform-owned HTML fragment styled exclusively via --yp-* CSS custom properties.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    public function render(array $settings, array $context, RenderMode $mode): string;
}
