<?php

namespace PagekitStudio\Contracts;

use PagekitStudio\Assets\Assets;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Enums\RenderMode;

/**
 * Contract for PHP-rendered host or plugin blocks invoked via `{% host_block 'type' %}`.
 *
 * Host blocks may also implement `PagekitStudio\Blocks\Contracts\DefinesBlock` so their
 * schema metadata automatically appears in the editor's `BlockManifest`.
 */
interface HostBlock
{
    /**
     * Canonical host block identifier (e.g. `checkout`, `cookie_consent`, `pricing_table`).
     */
    public function type(): string;

    /**
     * Render the block's HTML fragment.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    public function render(array $settings, array $context, RenderMode $mode): string;

    /**
     * Optional stylesheets, scripts, or head tags emitted ONLY when this host block is rendered.
     */
    public function assets(RenderRequest $request): Assets;
}
