<?php

namespace App\Studio\Drops;

use PagekitStudio\Laravel\Liquid\Drops\StudioDrop;

/**
 * Host-application Liquid drop representing the active document being rendered.
 */
class DocumentDrop extends StudioDrop
{
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $kind,
        public readonly string $channel,
        public readonly string $layout,
    ) {}
}
