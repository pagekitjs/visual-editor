<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

class DropCatalog
{
    public const VERSION = '1.0';

    /**
     * Export the versioned whitelisted Liquid Drop catalog for theme authors and MCP `get_drop_catalog`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'drops' => [
                'workspace' => [
                    'description' => 'Read-only active workspace brand metadata.',
                    'fields' => ['id', 'name', 'slug', 'currency', 'timezone'],
                ],
                'document' => [
                    'description' => 'Current document metadata.',
                    'fields' => ['id', 'title', 'kind', 'channel', 'layout'],
                ],
                'theme' => [
                    'description' => 'Pinned theme version and resolved design token settings.',
                    'fields' => ['id', 'version', 'digest', 'settings'],
                ],
                'section' => [
                    'description' => 'Current section being rendered.',
                    'fields' => ['id', 'type', 'settings', 'blocks', 'disabled', 'editor_attributes', 'inline_style'],
                ],
                'block' => [
                    'description' => 'Current block inside a section.blocks loop.',
                    'fields' => ['id', 'type', 'settings', 'disabled', 'editor_attributes'],
                ],
                'product' => [
                    'description' => 'Attached or referenced workspace product (when present in context).',
                    'fields' => ['id', 'name', 'slug', 'description', 'price_cents', 'currency', 'formatted_price', 'checkout_url'],
                ],
                'member' => [
                    'description' => 'Authenticated member on member/community routes only (null on public pages).',
                    'fields' => ['id', 'name', 'first_name', 'email'],
                ],
            ],
        ];
    }
}
