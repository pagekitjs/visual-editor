<?php

namespace PagekitStudio\Liquid\Drops;

use Closure;
use InvalidArgumentException;
use Keepsuit\Liquid\Drop;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Liquid\Contracts\DropProvider;

/**
 * Registry of host-provided Liquid drops.
 *
 * Feeds three places automatically:
 * 1. `ThemeLiquidEnvironmentFactory` — whitelists custom Drop classes in `TemplatePolicy`.
 * 2. `WebLiquidRenderer` — injects resolved drops into every section/layout render context.
 * 3. `DropCatalog` — exposes custom drop documentation alongside core engine drops.
 */
final class DropRegistry
{
    /**
     * Top-level Liquid variable names reserved by the core rendering engine.
     *
     * @var list<string>
     */
    public const RESERVED_KEYS = ['theme', 'section', 'block'];

    /** @var list<DropProvider> */
    private array $providers = [];

    /**
     * Register a `DropProvider` instance.
     */
    public function register(DropProvider $provider): self
    {
        $this->providers[] = $provider;

        return $this;
    }

    /**
     * Register a single custom Liquid drop / dynamic source via a closure resolver.
     *
     * @param  class-string<Drop>  $dropClass
     * @param  Closure(RenderRequest): mixed  $resolver
     * @param  list<string>  $fields
     * @param  list<class-string<Drop>>  $extraAllowedClasses
     * @param  list<string>  $themes  Optional theme IDs this dynamic source is scoped to (empty = global).
     * @param  list<string>  $templates  Optional template/layout names this dynamic source is scoped to (empty = all).
     */
    public function define(
        string $name,
        string $dropClass,
        Closure $resolver,
        string $description = '',
        array $fields = [],
        array $extraAllowedClasses = [],
        array $themes = [],
        array $templates = [],
    ): self {
        if ($name === '' || in_array($name, self::RESERVED_KEYS, true)) {
            throw new InvalidArgumentException("Drop name [{$name}] is empty or reserved by the core engine.");
        }

        if (! is_subclass_of($dropClass, Drop::class)) {
            throw new InvalidArgumentException("Drop class [{$dropClass}] must extend ".Drop::class.'.');
        }

        foreach ($extraAllowedClasses as $extraClass) {
            if (! is_subclass_of($extraClass, Drop::class)) {
                throw new InvalidArgumentException("Extra allowed drop class [{$extraClass}] must extend ".Drop::class.'.');
            }
        }

        return $this->register(new ClosureDropProvider(
            name: $name,
            dropClass: $dropClass,
            resolver: $resolver,
            description: $description,
            fields: $fields,
            extraAllowedClasses: $extraAllowedClasses,
            themes: $themes,
            templates: $templates,
        ));
    }

    /**
     * Resolve all host-registered drops for a render request.
     *
     * Reserved core keys (`theme`, `section`, `block`) are stripped so providers
     * cannot accidentally clobber engine internals.
     *
     * @return array<string, mixed>
     */
    public function resolveForRequest(RenderRequest $request): array
    {
        $resolved = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->resolve($request) as $key => $value) {
                if (! is_string($key) || $key === '' || in_array($key, self::RESERVED_KEYS, true)) {
                    continue;
                }

                $resolved[$key] = $value;
            }
        }

        return $resolved;
    }

    /**
     * Collect all unique Drop class names registered by host providers for `TemplatePolicy`.
     *
     * @return list<class-string<Drop>>
     */
    public function allowedClasses(): array
    {
        $classes = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->allowedClasses() as $className) {
                if (is_subclass_of($className, Drop::class)) {
                    $classes[] = $className;
                }
            }
        }

        return array_values(array_unique($classes));
    }

    /**
     * Collect catalog descriptions from all registered providers.
     *
     * @return array<string, array{description: string, fields: list<string>}>
     */
    public function describeAll(): array
    {
        $described = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->describe() as $key => $meta) {
                if (! is_string($key) || $key === '' || in_array($key, self::RESERVED_KEYS, true)) {
                    continue;
                }

                $described[$key] = $meta;
            }
        }

        return $described;
    }

    /**
     * @return list<DropProvider>
     */
    public function providers(): array
    {
        return $this->providers;
    }
}
