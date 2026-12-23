<?php

namespace PagekitStudio\Laravel\Blocks\Contracts;

use PagekitStudio\Laravel\Blocks\BlockDefinition;

/**
 * Implemented by self-describing platform or plugin block renderers so their
 * editor schema and rendering implementation never drift apart.
 */
interface DefinesBlock
{
    public function definition(): BlockDefinition;
}
