<?php

namespace PagekitStudio\Laravel\Liquid;

use PagekitStudio\Laravel\Contracts\PlatformBlockRenderer;
use PagekitStudio\Laravel\Enums\RenderMode;

class PlatformBlockRegistry
{
    /**
     * @var array<string, PlatformBlockRenderer>
     */
    private array $renderers = [];

    /**
     * @param  array<int, PlatformBlockRenderer>  $renderers
     */
    public function __construct(array $renderers = [])
    {
        foreach ($renderers as $renderer) {
            $this->register($renderer);
        }
    }

    public function register(PlatformBlockRenderer $renderer): void
    {
        $this->renderers[$renderer->type()] = $renderer;
    }

    public function get(string $type): ?PlatformBlockRenderer
    {
        return $this->renderers[$type] ?? null;
    }

    /**
     * @return array<string, PlatformBlockRenderer>
     */
    public function all(): array
    {
        return $this->renderers;
    }

    /**
     * @return array<int, string>
     */
    public function types(): array
    {
        return array_keys($this->renderers);
    }

    /**
     * Render a registered platform block, or return a safe comment placeholder if unknown.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $context
     */
    public function render(string $type, array $settings, array $context, RenderMode $mode): string
    {
        $renderer = $this->get($type);

        if ($renderer === null) {
            return '<!-- unknown platform block: '.e($type).' -->';
        }

        return $renderer->render($settings, $context, $mode);
    }
}
