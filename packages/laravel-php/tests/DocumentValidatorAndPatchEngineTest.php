<?php

namespace PagekitStudio\Laravel\Tests;

use PHPUnit\Framework\TestCase;
use PagekitStudio\Laravel\Documents\PatchEngine;
use PagekitStudio\Laravel\Documents\DocumentSchema;
use PagekitStudio\Laravel\Documents\DocumentValidator;
use PagekitStudio\Laravel\Documents\InMemorySectionSchemaRepository;
use PagekitStudio\Laravel\Documents\RichTextSanitizer;
use PagekitStudio\Laravel\Documents\UrlSettingValidator;
use PagekitStudio\Laravel\Enums\DocumentChannel;
use PagekitStudio\Laravel\Enums\DocumentKind;

class DocumentValidatorAndPatchEngineTest extends TestCase
{
    private DocumentValidator $validator;

    private PatchEngine $patchEngine;

    private RichTextSanitizer $sanitizer;

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $sampleThemeSchemas;

    protected function setUp(): void
    {
        parent::setUp();

        $urlValidator = new UrlSettingValidator;
        $this->sanitizer = new RichTextSanitizer($urlValidator);
        $repo = new InMemorySectionSchemaRepository;

        $this->sampleThemeSchemas = [
            'hero' => [
                'type' => 'hero',
                'name' => 'Hero',
                'channels' => ['web', 'email'],
                'limit' => 1,
                'max_blocks' => 2,
                'settings' => [
                    ['id' => 'headline', 'type' => 'text', 'required' => true, 'max_length' => 90],
                    ['id' => 'body', 'type' => 'richtext'],
                    ['id' => 'cta_url', 'type' => 'url'],
                    ['id' => 'bg_color', 'type' => 'color'],
                    ['id' => 'align', 'type' => 'select', 'options' => ['left', 'center'], 'default' => 'center'],
                    ['id' => 'padding_y', 'type' => 'range', 'min' => 0, 'max' => 120],
                ],
                'blocks' => [
                    [
                        'type' => 'badge',
                        'name' => 'Badge',
                        'limit' => 1,
                        'settings' => [
                            ['id' => 'text', 'type' => 'text', 'required' => true, 'max_length' => 40],
                        ],
                    ],
                ],
            ],
            'pricing' => [
                'type' => 'pricing',
                'name' => 'Pricing',
                'channels' => ['web'],
                'settings' => [
                    ['id' => 'product', 'type' => 'product_picker'],
                    ['id' => 'show_order_bumps', 'type' => 'checkbox'],
                ],
            ],
        ];

        $repo->register('tv_1', $this->sampleThemeSchemas);
        $this->validator = new DocumentValidator($repo, $this->sanitizer, $urlValidator);
        $this->patchEngine = new PatchEngine;
    }

    public function test_exports_json_schema_draft_2020_12(): void
    {
        $schema = DocumentSchema::toJsonSchema($this->sampleThemeSchemas);

        $this->assertSame('https://json-schema.org/draft/2020-12/schema', $schema['$schema']);
        $this->assertSame('2.0', $schema['properties']['schema_version']['const']);
        $this->assertSame(25, $schema['properties']['sections']['maxProperties']);
        $this->assertSame(DocumentSchema::MAX_BLOCKS_HARD_CAP, $schema['$defs']['section']['properties']['blocks']['maxProperties']);
        $this->assertSame(['hero', 'pricing'], $schema['$defs']['section']['properties']['type']['enum']);
    }

    public function test_validates_valid_document_with_css_variable_color_token(): void
    {
        $doc = [
            'schema_version' => '2.0',
            'kind' => 'page',
            'channel' => 'web',
            'layout' => 'page',
            'sections' => [
                'hero1' => [
                    'type' => 'hero',
                    'settings' => [
                        'headline' => 'Launch your course in a weekend',
                        'body' => '<p>Build and sell with <strong>Pagekit Studio</strong>.</p>',
                        'cta_url' => 'https://example.com/enroll',
                        'bg_color' => 'var(--yp-color-surface)',
                        'align' => 'center',
                        'padding_y' => 64,
                    ],
                    'blocks' => [
                        'b1' => [
                            'type' => 'badge',
                            'settings' => ['text' => 'Cohort opens Friday'],
                        ],
                    ],
                    'block_order' => ['b1'],
                ],
            ],
            'order' => ['hero1'],
        ];

        $issues = $this->validator->validate($doc, 'tv_1');

        $this->assertSame([], $issues);
    }

    public function test_returns_structured_issues_for_schema_and_security_violations(): void
    {
        $doc = [
            'schema_version' => '2.0',
            'kind' => 'email',
            'channel' => 'email',
            'layout' => 'email',
            'sections' => [
                'hero1' => [
                    'type' => 'hero',
                    'settings' => [
                        'headline' => str_repeat('a', 95),
                        'body' => '<p onclick="alert(1)">Hello</p><script>evil()</script>',
                        'cta_url' => 'javascript:alert(1)',
                        'bg_color' => 'rgb(0,0,0)',
                        'align' => 'right',
                    ],
                ],
                'price1' => [
                    'type' => 'pricing',
                    'settings' => [],
                ],
            ],
            'order' => ['hero1', 'price1'],
        ];

        $issues = $this->validator->validate($doc, 'tv_1');
        $byPathAndRule = array_map(
            static fn ($issue): string => "{$issue->path}:{$issue->rule}",
            $issues,
        );

        $this->assertContains('/sections/hero1/settings/headline:max_length', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/body:disallowed_markup', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/cta_url:unsafe_url', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/bg_color:color_format', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/align:enum', $byPathAndRule);
        $this->assertContains('/sections/price1/type:channel_not_supported', $byPathAndRule);
    }

    public function test_enforces_order_integrity_and_max_sections(): void
    {
        $sections = [];
        $order = [];

        for ($i = 1; $i <= 26; $i++) {
            $id = "s{$i}";
            $sections[$id] = ['type' => 'pricing', 'settings' => []];
            $order[] = $id;
        }

        $doc = [
            'schema_version' => '2.0',
            'kind' => 'page',
            'channel' => 'web',
            'layout' => 'page',
            'sections' => $sections,
            'order' => array_slice($order, 0, 25),
        ];

        $issues = $this->validator->validate($doc);
        $rules = array_map(static fn ($i): string => $i->rule, $issues);

        $this->assertContains('max_sections', $rules);
        $this->assertContains('order_mismatch', $rules);
    }

    public function test_rich_text_sanitizer_strips_scripts_and_unsafe_hrefs(): void
    {
        $dirty = '<p onclick="evil()">Hello <strong>world</strong> <a href="javascript:alert(1)">bad</a> <a href="https://pagekit-studio.dev" target="_blank">good</a></p><script>alert(1)</script>';

        $clean = $this->sanitizer->sanitize($dirty);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('<strong>world</strong>', $clean);
        $this->assertStringContainsString('href="https://pagekit-studio.dev"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    public function test_patch_engine_applies_ops_and_inverse_ops_round_trip(): void
    {
        $original = DocumentSchema::emptyDocument(DocumentKind::Page, DocumentChannel::Web);

        $result = $this->patchEngine->apply($original, [
            [
                'op' => 'add_section',
                'id' => 'hero1',
                'type' => 'hero',
                'settings' => ['headline' => 'Initial headline'],
            ],
            [
                'op' => 'add_section',
                'id' => 'price1',
                'type' => 'pricing',
                'after' => 'hero1',
                'settings' => ['show_order_bumps' => true],
            ],
            [
                'op' => 'add_block',
                'section' => 'hero1',
                'id' => 'b1',
                'type' => 'badge',
                'settings' => ['text' => 'New'],
            ],
            [
                'op' => 'set',
                'path' => '/sections/hero1/settings/headline',
                'value' => 'Ship your course by Sunday',
            ],
            [
                'op' => 'move',
                'section' => 'price1',
                'before' => 'hero1',
            ],
            [
                'op' => 'toggle_disabled',
                'section' => 'price1',
                'disabled' => true,
            ],
        ]);

        $this->assertSame(['price1', 'hero1'], $result->content['order']);
        $this->assertSame('Ship your course by Sunday', $result->content['sections']['hero1']['settings']['headline']);
        $this->assertSame(['b1'], $result->content['sections']['hero1']['block_order']);
        $this->assertTrue($result->content['sections']['price1']['disabled']);

        // Undo by applying inverseOps should restore the exact original empty document
        $undone = $this->patchEngine->apply($result->content, $result->inverseOps);

        $this->assertSame($original, $undone->content);
    }
}
