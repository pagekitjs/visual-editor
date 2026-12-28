<?php

namespace PagekitStudio\Liquid;

use Keepsuit\Liquid\Extensions\Extension;
use PagekitStudio\Liquid\Contracts\LiquidExtension;

/**
 * Registry of host and plugin Liquid extensions (tags, filter providers, and allowed Drop classes).
 */
final class LiquidExtensionRegistry
{
    /** @var list<LiquidExtension> */
    private array $extensions = [];

    /**
     * @param  list<LiquidExtension>  $extensions
     */
    public function __construct(array $extensions = [])
    {
        foreach ($extensions as $extension) {
            $this->register($extension);
        }
    }

    public function register(LiquidExtension $extension): void
    {
        $this->extensions[] = $extension;
    }

    /**
     * @return list<LiquidExtension>
     */
    public function all(): array
    {
        return $this->extensions;
    }

    /**
     * Return all extra Drop/value classes whitelisted by registered extensions.
     *
     * @return list<class-string>
     */
    public function allowedClasses(): array
    {
        $classes = [];

        foreach ($this->extensions as $extension) {
            array_push($classes, ...$extension->allowedClasses());
        }

        return array_values(array_unique($classes));
    }

    /**
     * Adapt every registered `LiquidExtension` into a native `0x15f/liquid` `Extension`.
     *
     * @return list<Extension>
     */
    public function toLiquidExtensions(): array
    {
        return array_map(
            static fn (LiquidExtension $ext): Extension => new class($ext) extends Extension
            {
                public function __construct(private readonly LiquidExtension $inner) {}

                public function getTags(): array
                {
                    return $this->inner->tags();
                }

                public function getFiltersProviders(): array
                {
                    return $this->inner->filterProviders();
                }
            },
            $this->extensions,
        );
    }

    /**
     * Deterministic cache-key fingerprint for the currently registered extensions.
     */
    public function signature(): string
    {
        if ($this->extensions === []) {
            return 'core';
        }

        $parts = [];

        foreach ($this->extensions as $ext) {
            $parts[] = implode(',', [
                $ext::class,
                ...$ext->tags(),
                ...$ext->filterProviders(),
                ...$ext->allowedClasses(),
            ]);
        }

        return sha1(implode('|', $parts));
    }
}
