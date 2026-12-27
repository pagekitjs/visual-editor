<?php

namespace PagekitStudio\Laravel\Exceptions;

use PagekitStudio\Laravel\Data\ValidationIssue;
use RuntimeException;

class PageValidationException extends RuntimeException
{
    /**
     * @param  array<int, ValidationIssue>  $issues
     */
    public function __construct(
        public readonly array $issues,
        string $message = 'Page failed schema validation.',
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
