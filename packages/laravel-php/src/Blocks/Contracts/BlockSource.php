<?php

namespace PagekitStudio\Laravel\Blocks\Contracts;

use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockDefinition;

interface BlockSource
{
    /**
     * Stable identifier used in manifest cache keys (e.g. "theme", "platform", "config").
     */
    public function id(): string;

    /**
     * Yield all block definitions supplied by this source for the given tenant/theme/channel context.
     *
     * @return iterable<BlockDefinition>
     */
    public function definitions(BlockContext $context): iterable;

    /**
     * Fast cache fingerprint representing the current state of this source for `$context`.
     */
    public function fingerprint(BlockContext $context): string;
}
