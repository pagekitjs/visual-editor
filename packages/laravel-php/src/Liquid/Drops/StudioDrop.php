<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;

/**
 * Convenience base class for host-defined Liquid Drops.
 *
 * Host applications may extend `StudioDrop` (or `Keepsuit\Liquid\Drop` directly)
 * to expose safe, read-only domain objects to Liquid templates.
 */
abstract class StudioDrop extends Drop {}
