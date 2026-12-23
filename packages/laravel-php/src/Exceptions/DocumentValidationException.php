<?php

namespace PagekitStudio\Laravel\Exceptions;

use RuntimeException;
use PagekitStudio\Laravel\Data\ValidationIssue;

class DocumentValidationException extends RuntimeException
{
    /**
     * @param  array<int, ValidationIssue>  $issues
     */
    public function __construct(
        public readonly array $issues,
        string $message = 'Document failed schema validation.',
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(
            static fn (ValidationIssue $issue): array => $issue->toArray(),
            $this->issues,
        );
    }
}
