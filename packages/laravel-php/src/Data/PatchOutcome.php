<?php

namespace PagekitStudio\Laravel\Data;

/**
 * Pure, framework-agnostic result returned by PatchEngine::apply().
 *
 * Host applications can map these fields onto their own persistence models.
 */
final readonly class PatchOutcome
{
    /**
     * @param  array<string, mixed>  $content
     * @param  array<int, array<string, mixed>>  $appliedOps
     * @param  array<int, array<string, mixed>>  $inverseOps
     */
    public function __construct(
        public array $content,
        public array $appliedOps,
        public array $inverseOps,
    ) {}
}
