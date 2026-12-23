<?php

namespace PagekitStudio\Laravel\Exceptions;

use RuntimeException;

class DocumentVersionConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $documentId,
        public readonly int $expectedVersion,
        public readonly int $currentVersion,
    ) {
        parent::__construct(
            "Document {$documentId} version conflict: expected base_version {$expectedVersion}, current version is {$currentVersion}.",
        );
    }
}
