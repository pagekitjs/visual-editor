<?php

namespace PagekitStudio\Liquid\Drops;

class DropCatalog
{
    public const VERSION = '1.0';

    public function __construct(
        private readonly DropRegistry $dropRegistry = new DropRegistry,
    ) {}

    /**
     * Export the versioned whitelisted Liquid Drop catalog (core engine drops
     * plus any host-registered custom drops) for theme authors and MCP `get_drop_catalog`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $coreDrops = [
            'theme' => [
                'description' => 'Pinned theme version, palette, and resolved design token settings.',
                'fields' => ['id', 'version', 'digest', 'settings', 'palette', 'palette_entries', 'text_color'],
            ],
            'section' => [
                'description' => 'Current section being rendered.',
                'fields' => ['id', 'type', 'settings', 'blocks', 'disabled', 'editor_attributes'],
            ],
            'block' => [
                'description' => 'Current block inside a section or container block.',
                'fields' => ['id', 'type', 'settings', 'blocks', 'disabled', 'static', 'editor_attributes'],
            ],
        ];

        return [
            'version' => self::VERSION,
            'drops' => array_merge($coreDrops, $this->dropRegistry->describeAll()),
        ];
    }
}
