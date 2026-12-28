<?php

namespace PagekitStudio\Liquid\Contracts;

use Keepsuit\Liquid\Filters\FiltersProvider;
use Keepsuit\Liquid\Tag;

/**
 * Extension point for registering custom Liquid tags, filter providers, and
 * TemplatePolicy-whitelisted Drop classes without modifying the core renderer.
 */
interface LiquidExtension
{
    /**
     * @return list<class-string<Tag>>
     */
    public function tags(): array;

    /**
     * @return list<class-string<FiltersProvider>>
     */
    public function filterProviders(): array;

    /**
     * Additional Drop/value classes allowed by Liquid's `TemplatePolicy`.
     *
     * @return list<class-string>
     */
    public function allowedClasses(): array;
}
