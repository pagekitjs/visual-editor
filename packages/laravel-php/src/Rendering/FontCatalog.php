<?php

namespace PagekitStudio\Rendering;

/**
 * Immutable font catalogue injected into the rendering pipeline (replaces runtime configuration reads).
 */
final readonly class FontCatalog
{
    /**
     * @param  array<string, array<string, mixed>>  $fonts
     */
    public function __construct(
        private array $fonts = [],
    ) {}

    /**
     * @param  array<mixed, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $normalized = [];

        foreach ($raw as $key => $entry) {
            if (is_string($key) && is_array($entry)) {
                $normalized[strtolower(trim($key))] = $entry;
            }
        }

        return new self($normalized);
    }

    public static function empty(): self
    {
        return new self;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function toArray(): array
    {
        return $this->fonts;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->fonts);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $key): ?array
    {
        return $this->fonts[strtolower(trim($key))] ?? null;
    }
}
