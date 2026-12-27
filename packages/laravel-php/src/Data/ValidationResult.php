<?php

namespace PagekitStudio\Data;

/**
 * Structured outcome of `PageValidator::check()`, separating blocking errors
 * (structural corruption & security violations) from non-blocking authoring warnings.
 */
final readonly class ValidationResult
{
    /**
     * @param  list<ValidationIssue>  $errors
     * @param  list<ValidationIssue>  $warnings
     */
    public function __construct(
        public array $errors = [],
        public array $warnings = [],
    ) {}

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * @return list<ValidationIssue>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return list<ValidationIssue>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * @return list<ValidationIssue>
     */
    public function all(): array
    {
        return [...$this->errors, ...$this->warnings];
    }

    /**
     * Format errors for HTTP 422 JSON responses.
     *
     * @return list<array<string, mixed>>
     */
    public function errorsToArray(): array
    {
        return array_map(
            static fn (ValidationIssue $issue): array => $issue->toArray(),
            $this->errors,
        );
    }

    /**
     * Format non-blocking advisories for HTTP 200 JSON responses.
     *
     * @return list<array<string, mixed>>
     */
    public function warningsToArray(): array
    {
        return array_map(
            static fn (ValidationIssue $issue): array => $issue->toArray(),
            $this->warnings,
        );
    }
}
