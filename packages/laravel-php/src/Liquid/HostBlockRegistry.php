<?php

namespace PagekitStudio\Liquid;

use PagekitStudio\Assets\AssetCollector;
use PagekitStudio\Contracts\HostBlock;
use PagekitStudio\Data\RenderRequest;

/**
 * Registry of host- and plugin-owned `HostBlock` renderers invoked via `{% host_block 'type' %}`.
 */
final class HostBlockRegistry
{
    /** @var array<string, HostBlock> */
    private array $blocks = [];

    /**
     * @param  array<int, HostBlock>  $blocks
     */
    public function __construct(array $blocks = [])
    {
        foreach ($blocks as $block) {
            $this->register($block);
        }
    }

    public function register(HostBlock $block): void
    {
        $this->blocks[$block->type()] = $block;
    }

    public function get(string $type): ?HostBlock
    {
        return $this->blocks[$type] ?? null;
    }

    public function has(string $type): bool
    {
        return isset($this->blocks[$type]);
    }

    /**
     * @return array<string, HostBlock>
     */
    public function all(): array
    {
        return $this->blocks;
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->blocks);
    }

    /**
     * Render a registered host block and collect its assets (pay-for-what-you-use),
     * or emit a safe HTML comment placeholder if the block type is unregistered.
     *
     * @param  array<string, mixed>  $settings
     */
    public function render(
        string $type,
        array $settings,
        RenderRequest $request,
        ?AssetCollector $collector = null,
    ): string {
        $block = $this->get($type);

        if ($block === null) {
            $safeType = htmlspecialchars($type, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            return "<!-- unknown host block: {$safeType} -->";
        }

        if ($collector !== null) {
            $collector->addAssets($block->assets($request));
        }

        return $block->render($settings, $request->context, $request->mode);
    }
}
