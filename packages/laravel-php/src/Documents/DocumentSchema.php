<?php

namespace PagekitStudio\Laravel\Documents;

use PagekitStudio\Laravel\Enums\DocumentChannel;
use PagekitStudio\Laravel\Enums\DocumentKind;

final class DocumentSchema
{
    public const VERSION = '2.0';

    public const MAX_SECTIONS = 25;

    public const MAX_BLOCKS_PER_SECTION = 50;

    public const MAX_BLOCKS_HARD_CAP = 500;

    public const MAX_DOCUMENT_BYTES = 524288;

    public const NODE_ID_PATTERN = '/^[a-zA-Z0-9_-]{1,64}$/';

    /**
     * All supported normalised setting types (mirrors `SettingTypeRegistry`).
     *
     * @var array<int, string>
     */
    public const SETTING_TYPES = [
        'text',
        'textarea',
        'richtext',
        'inline_richtext',
        'number',
        'range',
        'checkbox',
        'select',
        'text_alignment',
        'typography_preset',
        'color',
        'palette_color',
        'color_palette',
        'gradient',
        'image',
        'video',
        'url',
        'link_list',
        'entity',
        'font',
        'spacing',
        'header',
        'paragraph',
    ];

    /**
     * Create a valid empty Document Schema v2.0 envelope.
     *
     * @return array<string, mixed>
     */
    public static function emptyDocument(
        DocumentKind $kind = DocumentKind::Page,
        ?DocumentChannel $channel = null,
        ?string $layout = null,
    ): array {
        return [
            'schema_version' => self::VERSION,
            'kind' => $kind->value,
            'channel' => ($channel ?? $kind->defaultChannel())->value,
            'layout' => $layout ?? $kind->defaultLayout(),
            'sections' => [],
            'order' => [],
        ];
    }

    /**
     * Export the Document Schema v2.0 envelope (and optional section schemas)
     * as JSON Schema Draft 2020-12.
     *
     * @param  array<string, array<string, mixed>>|null  $sectionSchemas
     * @return array<string, mixed>
     */
    public static function toJsonSchema(?array $sectionSchemas = null): array
    {
        $sectionTypeProperty = ['type' => 'string', 'minLength' => 1, 'maxLength' => 64];

        if ($sectionSchemas !== null && $sectionSchemas !== []) {
            $sectionTypeProperty['enum'] = array_keys($sectionSchemas);
        }

        $schemaId = (function_exists('app') && app()->bound('config') && is_string(config('pagekit-studio.document_schema_id')))
            ? (string) config('pagekit-studio.document_schema_id')
            : 'https://example.com/schemas/document.schema.json';

        $schema = [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            '$id' => $schemaId,
            'title' => 'Studio Document Schema v2.0',
            'type' => 'object',
            'required' => ['schema_version', 'kind', 'channel', 'layout', 'sections', 'order'],
            'additionalProperties' => false,
            'properties' => [
                'schema_version' => [
                    'type' => 'string',
                    'const' => self::VERSION,
                ],
                'kind' => [
                    'type' => 'string',
                    'enum' => array_map(static fn (DocumentKind $k): string => $k->value, DocumentKind::cases()),
                ],
                'channel' => [
                    'type' => 'string',
                    'enum' => array_map(static fn (DocumentChannel $c): string => $c->value, DocumentChannel::cases()),
                ],
                'layout' => [
                    'type' => 'string',
                    'minLength' => 1,
                    'maxLength' => 64,
                ],
                'sections' => [
                    'type' => 'object',
                    'maxProperties' => self::MAX_SECTIONS,
                    'propertyNames' => [
                        'pattern' => '^[a-zA-Z0-9_-]{1,64}$',
                    ],
                    'additionalProperties' => [
                        '$ref' => '#/$defs/section',
                    ],
                ],
                'order' => [
                    'type' => 'array',
                    'maxItems' => self::MAX_SECTIONS,
                    'uniqueItems' => true,
                    'items' => [
                        'type' => 'string',
                        'pattern' => '^[a-zA-Z0-9_-]{1,64}$',
                    ],
                ],
            ],
            '$defs' => [
                'section' => [
                    'type' => 'object',
                    'required' => ['type', 'settings'],
                    'additionalProperties' => false,
                    'properties' => [
                        'type' => $sectionTypeProperty,
                        'disabled' => ['type' => 'boolean'],
                        'settings' => [
                            'type' => 'object',
                            'additionalProperties' => true,
                        ],
                        'blocks' => [
                            'type' => 'object',
                            'maxProperties' => self::MAX_BLOCKS_HARD_CAP,
                            'propertyNames' => [
                                'pattern' => '^[a-zA-Z0-9_-]{1,64}$',
                            ],
                            'additionalProperties' => [
                                '$ref' => '#/$defs/block',
                            ],
                        ],
                        'block_order' => [
                            'type' => 'array',
                            'maxItems' => self::MAX_BLOCKS_HARD_CAP,
                            'uniqueItems' => true,
                            'items' => [
                                'type' => 'string',
                                'pattern' => '^[a-zA-Z0-9_-]{1,64}$',
                            ],
                        ],
                    ],
                ],
                'block' => [
                    'type' => 'object',
                    'required' => ['type', 'settings'],
                    'additionalProperties' => false,
                    'properties' => [
                        'type' => [
                            'type' => 'string',
                            'minLength' => 1,
                            'maxLength' => 64,
                        ],
                        'disabled' => ['type' => 'boolean'],
                        'settings' => [
                            'type' => 'object',
                            'additionalProperties' => true,
                        ],
                    ],
                ],
            ],
        ];

        if ($sectionSchemas !== null && $sectionSchemas !== []) {
            $schema['x-section-schemas'] = $sectionSchemas;
        }

        return $schema;
    }
}
