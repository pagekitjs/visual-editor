<?php

namespace PagekitStudio\Laravel\Exceptions;

use RuntimeException;

class PageVersionConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $pageId,
        public readonly int $expectedVersion,
        public readonly int $currentVersion,
    ) {
        parent::__construct(
            "Page {$pageId} version conflict: expected base_version {$expectedVersion}, current version is {$currentVersion}.",
        );
    }
}
