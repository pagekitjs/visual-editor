<?php

namespace PagekitStudio\Laravel\Liquid\Contracts;

use Keepsuit\Liquid\Drop;
use PagekitStudio\Laravel\Data\RenderRequest;

/**
 * Contract for host applications to expose domain-specific Liquid drops
 * (e.g. `document`, `workspace`, `product`, `member`, `post`, `cart`)
 * to theme templates without modifying the package.
 */
interface DropProvider
{
    /**
     * Resolve top-level Liquid variables for the current render request.
     *
     * Keys become top-level Liquid variable names (e.g. `'product' => ProductDrop::fromArray(...)`).
     * Return an empty array or omit keys when a drop does not apply to the request.
     * Core keys (`theme`, `section`, `block`) are reserved by the engine.
     *
     * @return array<string, mixed>
     */
    public function resolve(RenderRequest $request): array;

    /**
     * Drop classes (including any nested Drop classes returned by methods/properties)
     * that must be whitelisted in the sandboxed `0x15f/liquid` `TemplatePolicy`.
     *
     * @return list<class-string<Drop>>
     */
    public function allowedClasses(): array;

    /**
     * Catalog metadata for theme authors, editor autocomplete, and MCP `get_drop_catalog`.
     *
     * Keyed by top-level Liquid variable name.
     *
     * @return array<string, array{description: string, fields: list<string>}>
     */
    public function describe(): array;
}
