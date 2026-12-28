<?php

namespace PagekitStudio\Assets\Contracts;

use PagekitStudio\Assets\Assets;
use PagekitStudio\Data\RenderRequest;

/**
 * Host or plugin hook that contributes stylesheets, scripts, or `<head>` tags to a page render.
 *
 * Replaces hardcoded platform CSS with an explicit, opt-in extension point.
 */
interface AssetContributor
{
    public function assets(RenderRequest $request): Assets;
}
