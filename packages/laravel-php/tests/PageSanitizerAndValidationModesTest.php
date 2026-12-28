<?php

namespace PagekitStudio\Tests;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Data\StoredPage;
use PagekitStudio\Enums\ValidationMode;
use PagekitStudio\Pages\PageSanitizer;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Support\StudioOptions;

final class PageSanitizerAndValidationModesTest extends TestCase
{
    public function test_page_sanitizer_repairs_structure_and_sanitizes_unsafe_inputs_without_blocking(): void
    {
        $urlValidator = new UrlSettingValidator;
        $sanitizer = new PageSanitizer(new RichTextSanitizer($urlValidator), $urlValidator);

        $sectionSchemas = [
            'hero' => [
                'settings' => [
                    ['id' => 'bg_color', 'type' => 'color'],
                ],
                'blocks' => [
                    [
                        'type' => 'button',
                        'settings' => [
                            ['id' => 'label', 'type' => 'text'],
                            ['id' => 'url', 'type' => 'url'],
                        ],
                    ],
                ],
            ],
        ];

        $dirtyPage = [
            'sections' => [
                'hero' => [
                    'type' => 'hero',
                    'settings' => [
                        'bg_color' => '#fff; background: url(evil.js)',
                    ],
                    'blocks' => [
                        'btn1' => [
                            'type' => 'button',
                            'settings' => [
                                'label' => '<script>alert(1)</script>Click me',
                                'url' => 'javascript:alert(1)',
                            ],
                        ],
                        'orphan_block' => [
                            'type' => 'button',
                        ],
                    ],
                    'block_order' => ['missing_id', 'btn1', 'btn1'],
                ],
            ],
            'order' => ['ghost_section'],
        ];

        $result = $sanitizer->sanitize($dirtyPage, $sectionSchemas);
        $clean = $result['content'];

        $this->assertSame('2.0', $clean['schema_version']);
        $this->assertSame('page', $clean['layout']);
        $this->assertSame(['hero'], $clean['order']);
        $this->assertSame(['btn1', 'orphan_block'], $clean['sections']['hero']['block_order']);
        $this->assertSame([], $clean['sections']['hero']['blocks']['orphan_block']['settings']);
        $this->assertSame('', $clean['sections']['hero']['settings']['bg_color']);
        $this->assertSame('', $clean['sections']['hero']['blocks']['btn1']['settings']['url']);
        $this->assertSame('Click me', $clean['sections']['hero']['blocks']['btn1']['settings']['label']);

        $warningRules = array_map(static fn ($w): string => $w->rule, $result['warnings']);
        $this->assertContains('sanitized_css', $warningRules);
        $this->assertContains('sanitized_url', $warningRules);
        $this->assertContains('sanitized_markup', $warningRules);
    }

    public function test_studio_options_maps_validation_modes_from_config(): void
    {
        $defaults = StudioOptions::fromArray([]);
        $this->assertSame(ValidationMode::Sanitize, $defaults->draftValidationMode);
        $this->assertSame(ValidationMode::Off, $defaults->publishValidationMode);

        $disabled = StudioOptions::fromArray([
            'validation' => [
                'draft_mode' => false,
                'publish_mode' => 'strict',
            ],
        ]);
        $this->assertSame(ValidationMode::Off, $disabled->draftValidationMode);
        $this->assertSame(ValidationMode::Strict, $disabled->publishValidationMode);
    }

    public function test_stored_page_state_payload_includes_version_number_and_name(): void
    {
        $page = new StoredPage(
            id: 'doc-1',
            title: 'Home',
            slug: 'home',
            status: 'published',
            version: 4,
            draftContent: ['schema_version' => '2.0', 'layout' => 'page', 'sections' => [], 'order' => []],
        );

        $state = $page->toStateArray();
        $this->assertSame(4, $state['version_number']);
        $this->assertSame(4, $state['version']);
        $this->assertSame('Home', $state['name']);
    }
}
