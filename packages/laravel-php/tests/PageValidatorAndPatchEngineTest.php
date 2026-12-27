<?php

namespace PagekitStudio\Tests;

use PagekitStudio\Pages\InMemorySectionSchemaRepository;
use PagekitStudio\Pages\PageSchema;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\PatchEngine;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PHPUnit\Framework\TestCase;

class PageValidatorAndPatchEngineTest extends TestCase
{
    private PageValidator $validator;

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
                'settings' => [
                    ['id' => 'product', 'type' => 'product_picker'],
                    ['id' => 'show_order_bumps', 'type' => 'checkbox'],
                ],
            ],
        ];

        $repo->register('tv_1', $this->sampleThemeSchemas);
        $this->validator = new PageValidator($repo, $this->sanitizer, $urlValidator);
        $this->patchEngine = new PatchEngine;
    }

    public function test_exports_json_schema_draft_2020_12(): void
    {
        $schema = PageSchema::toJsonSchema($this->sampleThemeSchemas);

        $this->assertSame('https://json-schema.org/draft/2020-12/schema', $schema['$schema']);
        $this->assertSame('2.0', $schema['properties']['schema_version']['const']);
        $this->assertSame(25, $schema['properties']['sections']['maxProperties']);
        $this->assertSame(PageSchema::MAX_BLOCKS_HARD_CAP, $schema['$defs']['section']['properties']['blocks']['maxProperties']);
        $this->assertSame(['hero', 'pricing'], $schema['$defs']['section']['properties']['type']['enum']);
        $this->assertSame(['schema_version', 'layout', 'sections', 'order'], $schema['required']);
    }

    public function test_validates_valid_page_with_css_variable_color_token(): void
    {
        $page = [
            'schema_version' => '2.0',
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

        $issues = $this->validator->strict()->validate($page, 'tv_1');

        $this->assertSame([], $issues);
    }

    public function test_returns_structured_issues_for_schema_and_security_violations(): void
    {
        $page = [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => [
                'hero1' => [
                    'type' => 'hero',
                    'settings' => [
                        'headline' => str_repeat('a', 95),
                        'body' => '<p onclick="alert(1)">Hello</p><script>evil()</script>',
                        'cta_url' => 'javascript:alert(1)',
                        'bg_color' => 'not-a-color',
                        'align' => 'right',
                    ],
                ],
                'hero2' => [
                    'type' => 'hero',
                    'settings' => [
                        'headline' => 'Duplicate hero',
                    ],
                ],
            ],
            'order' => ['hero1', 'hero2'],
        ];

        $issues = $this->validator->strict()->validate($page, 'tv_1');
        $byPathAndRule = array_map(
            static fn ($issue): string => "{$issue->path}:{$issue->rule}",
            $issues,
        );

        $this->assertContains('/sections/hero1/settings/headline:max_length', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/body:disallowed_markup', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/cta_url:unsafe_url', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/bg_color:color_format', $byPathAndRule);
        $this->assertContains('/sections/hero1/settings/align:enum', $byPathAndRule);
        $this->assertContains('/sections/hero2:section_limit', $byPathAndRule);
    }

    public function test_draft_mode_never_blocks_save_on_authoring_rules_but_always_blocks_security_and_corruption(): void
    {
        // Duplicated block exceeding limit, cleared required field, extra key, stringified number, relative URL, rgba color
        $draftPage = [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => [
                'hero1' => [
                    'type' => 'hero',
                    'settings' => [
                        'headline' => '',
                        'cta_url' => 'about',
                        'bg_color' => 'rgba(15, 23, 42, 0.8)',
                        'padding_y' => '48',
                        'legacy_extra_key' => 'kept safely',
                    ],
                    'blocks' => [
                        'b1' => ['type' => 'badge', 'settings' => ['text' => 'First']],
                        'b2' => ['type' => 'badge', 'settings' => ['text' => 'Duplicated']],
                    ],
                    'block_order' => ['b1', 'b2'],
                ],
                'hero2' => [
                    'type' => 'hero',
                    'settings' => ['headline' => 'Duplicated hero'],
                ],
            ],
            'order' => ['hero1', 'hero2'],
        ];

        $draftResult = $this->validator->forDraft()->check($draftPage, 'tv_1');

        $this->assertTrue($draftResult->passes(), 'Draft saves must not be blocked by authoring/schema rules.');
        $this->assertNotEmpty($draftResult->warnings());

        $warningRules = array_map(static fn ($w): string => $w->rule, $draftResult->warnings());
        $this->assertContains('required', $warningRules);
        $this->assertContains('unknown_setting', $warningRules);
        $this->assertContains('block_limit', $warningRules);
        $this->assertContains('section_limit', $warningRules);

        // Security violations STILL fail hard in Draft mode
        $unsafePage = [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => [
                'hero1' => [
                    'type' => 'hero',
                    'settings' => [
                        'headline' => 'Safe',
                        'body' => '<script>alert(1)</script>',
                        'cta_url' => 'javascript:alert(1)',
                        'bg_color' => '#000; }</style><script>alert(1)</script>',
                    ],
                ],
            ],
            'order' => ['hero1'],
        ];

        $unsafeResult = $this->validator->forDraft()->check($unsafePage, 'tv_1');
        $this->assertTrue($unsafeResult->fails());

        $errorRules = array_map(static fn ($e): string => $e->rule, $unsafeResult->errors());
        $this->assertContains('disallowed_markup', $errorRules);
        $this->assertContains('unsafe_url', $errorRules);
        $this->assertContains('unsafe_css', $errorRules);
    }

    public function test_omitted_required_setting_with_schema_default_passes_strict_validation(): void
    {
        $sectionSchemas = [
            'cards' => [
                'type' => 'cards',
                'name' => 'Cards',
                'settings' => [],
                'blocks' => [
                    [
                        'type' => 'card',
                        'name' => 'Card',
                        'settings' => [
                            ['id' => 'title', 'type' => 'text', 'required' => true, 'default' => 'Card title'],
                            ['id' => 'spacing', 'type' => 'spacing'],
                        ],
                    ],
                ],
            ],
        ];

        $page = [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => [
                'c1' => [
                    'type' => 'cards',
                    'settings' => [],
                    'blocks' => [
                        'b1' => [
                            'type' => 'card',
                            'settings' => [
                                'spacing' => ['margin' => ['top' => '', 'bottom' => 16], 'padding' => ['top' => null]],
                            ],
                        ],
                    ],
                    'block_order' => ['b1'],
                ],
            ],
            'order' => ['c1'],
        ];

        $this->assertSame([], $this->validator->strict()->validate($page, null, $sectionSchemas));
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

        $page = [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => $sections,
            'order' => array_slice($order, 0, 25),
        ];

        $issues = $this->validator->validate($page);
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
        $original = PageSchema::emptyPage();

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

        // Undo by applying inverseOps should restore the exact original empty page
        $undone = $this->patchEngine->apply($result->content, $result->inverseOps);

        $this->assertSame($original, $undone->content);
    }
}
